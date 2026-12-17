<?php

namespace Kompo\Searchbar\SearchItems\Filterables\FilterableColumn;

use Kompo\Searchbar\SearchItems\Filterables\AcceptFullTextSearch;
use Kompo\Searchbar\SearchItems\Filterables\Filterable;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\EntityType\EntityType;
use Kompo\Searchbar\SearchItems\Rules\FilterableRule;
use Kompo\Searchbar\SearchItems\Rules\UnusableRuleData;

class FilterableColumn extends Filterable
{
    use AcceptFullTextSearch;

    protected string $column;
    protected FilterableColumnTypeEnum $inputType;
    protected ?EntityType $entityType;

    // Flags, not closures: the filterables are rebuilt from the searchable for every rule (saved ones included).
    protected bool $digitsOnly = false;
    protected ?string $digitsCountryCode = null;
    protected int $digitsNationalLength = 10;
    protected bool $allowsEmpty = true;

    public function __construct(string $column, FilterableColumnTypeEnum $inputType, ?EntityType $entityType = null)
    {
        $this->column = $column;
        $this->inputType = $inputType;
        $this->entityType = $entityType;
    }

    /**
     * Text operators (contains, equals and their negations) compare digits only, on both sides: "(514) 555-1234",
     * "514.555.1234" and "5145551234" find the same number, however it is stored. A typed value without any digit is
     * compared as typed. With $countryCode, a typed number made of that code and a national number ($nationalLength
     * digits) is that national number too, and the reverse: "+1 514 555-1234" (as SISC displays numbers) finds the
     * numbers stored as "5145551234", "equals 5145551234" finds "+15145551234".
     */
    public function searchDigitsOnly(?string $countryCode = null, int $nationalLength = 10): static
    {
        $this->digitsOnly = true;
        $this->digitsCountryCode = $countryCode === null ? null : (preg_replace('/\D+/', '', $countryCode) ?: null);
        $this->digitsNationalLength = $nationalLength;

        return $this;
    }

    public function searchesDigitsOnly(): bool
    {
        return $this->digitsOnly;
    }

    /** Whether it offers "is empty" and "is not empty": no value, or no related record with one for a relation. */
    public function allowEmpty(bool $allow = true): static
    {
        $this->allowsEmpty = $allow;

        return $this;
    }

    /** @return OperatorEnum[] the operators of this filter: its type's, and the empty ones when allowed. */
    public function operatorOptions(): array
    {
        return [
            ...$this->getInputType()->operatorOptions(),
            ...($this->allowsEmpty ? [OperatorEnum::IS_EMPTY, OperatorEnum::IS_NOT_EMPTY] : []),
        ];
    }

    public function defaultOperator(): ?OperatorEnum
    {
        return $this->getInputType()->defaultOperator();
    }

    /**
     * The digit strings a typed value stands for (searchDigitsOnly()): its digits, then the same number with or
     * without the country code. [] when it has no digit.
     */
    public function searchDigits($value): array
    {
        $digits = preg_replace('/\D+/', '', is_scalar($value) ? (string) $value : '');

        if ($digits === '') {
            return [];
        }

        $code = $this->digitsCountryCode;
        $national = $this->digitsNationalLength;

        return array_values(array_unique(array_filter([
            $digits,
            $code !== null && strlen($digits) === strlen($code) + $national && str_starts_with($digits, $code) ? substr($digits, strlen($code)) : null,
            $code !== null && strlen($digits) === $national ? $code . $digits : null,
        ])));
    }

    /** The "all" option stands for every option: their ids (not their labels, which matched nothing). */
    public function defaultValueParsed($val)
    {
        $entityType = $this->getEntityType();

        if($entityType && $entityType->hasAllowAllOption() && is_array($val) && in_array('all', $val)) {
            return collect($entityType->optionsWithLabels())->keys()->reject(fn($key) => $key === 'all')->values()->all();
        }

        return $val;
    }

    // INLINE EDITION (rule pills)
    public function supportsInlineEdit(): bool
    {
        return true;
    }

    /** Enter picks an option in selects and confirms a typed date in pickers: it only applies on the others. */
    public function inlineEnterApplies(): bool
    {
        return !in_array($this->getInputType(), [
            FilterableColumnTypeEnum::DATE,
            FilterableColumnTypeEnum::ENUM,
            FilterableColumnTypeEnum::SELECT,
            FilterableColumnTypeEnum::RELATION_SELECT,
        ], true);
    }

    public function getInlineEditor($name, $value = null, $operator = null, $onApply = null, bool $inForm = false)
    {
        if ($operator && !$operator->needsValue()) {
            return null;
        }

        [$options, $serverSearch] = $this->selectOptions($value);

        return $this->getInputType()->inlineInput($name, $onApply, $value, $options, $operator, $serverSearch, $inForm);
    }

    public function normalizeInlineValue($value, $operator = null)
    {
        return $this->getInputType()->normalizeValue($value, $operator);
    }

    public function valueFromSearchText(string $text): ?array
    {
        return $this->getInputType()->parseSearchText($text, fn() => $this->getEntityType()?->optionsWithLabels() ?: []);
    }

    // GETTERS
    public function getColumn()
    {
        return $this->column;
    }

    public function getInputType()
    {
        return $this->inputType;
    }

    public function getEntityType()
    {
        return $this->entityType?->injectContext($this->searchContextService);
    }

    public function getRuleInstance($params)
    {
        return $this->getInputType()->getRuleInstance(array_merge([
            'column' => $this->getColumn(),
            'operator' => $this->getInputType()->defaultOperator(),
        ], $params));
    }

    /**
     * On the column and rule class declared now (a stored pill kept the column it was saved with). One of the field's
     * operators (none stored: its default), the value in that operator's shape; no value is a pending pill.
     */
    public function ruleFromData(array $data): FilterableRule
    {
        $type = $this->getInputType();
        $operator = static::storedOperator($data) ?? $type->defaultOperator();

        if (!in_array($operator, $this->operatorOptions(), true)) {
            throw new UnusableRuleData('invalid_operator', $operator->name);
        }

        return $this->getRuleInstance(['operator' => $operator, 'value' => $type->normalizeValue($data['value'] ?? null, $operator)]);
    }

    /**
     * [options, ajaxPayload|null] of this filter's select. A relation over searchbar.relation-search-threshold records
     * (that can be searched) sends only its selected values, labelled; the others come from
     * SearchKomponentUtils::searchbarRelationOptions() as the user types. The payload names the filter: Kompo's
     * option search sends nothing else about the select (no field name, no form values).
     */
    protected function selectOptions($value): array
    {
        $entityType = $this->getEntityType();

        if (!$entityType) {
            return [[], null];
        }

        $selected = is_array($value) ? $value : ($value === null ? [] : [$value]);
        $key = $this->getFilterKey();

        if ($key !== null && $this->getInputType()->offersOptions() && $entityType->searchesOnServer()) {
            return [$entityType->selectedOptions($selected), ['searchbar_filter' => $key]];
        }

        return [$entityType->optionsForInput($selected) ?: [], null];
    }

    /**
     * @deprecated use getInlineEditor(). No longer prefilled with the navbar search: a "Search by" chip applies
     * that text itself (SearchStateController::columnChip), and it was wrong content for date/number editors.
     */
    public function getInlineInput($name, $onEnter = null, $defaultValue = null)
    {
        return $this->getInlineEditor($name, $defaultValue, null, $onEnter);
    }
}