<?php

namespace Kompo\Searchbar\SearchItems\Filterables;

use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\OperatorEnum;
use Kompo\Searchbar\SearchItems\Rules\FilterableRule;
use Kompo\Searchbar\SearchItems\Rules\UnusableRuleData;
use Kompo\Searchbar\SearchItems\SearchItem;

abstract class Filterable extends SearchItem
{
    protected $name;
    protected $assignedRule;
    protected ?string $filterKey = null;

    public function setName($name)
    {
        $this->name = $name;

        return $this;
    }

    /** Its key in the searchable's filterables() (set by decoratedFilterables()): selects that search on the server name it. */
    public function setFilterKey(?string $key): static
    {
        $this->filterKey = $key;

        return $this;
    }

    public function getFilterKey(): ?string
    {
        return $this->filterKey ?? $this->assignedRule?->getKeyReference();
    }

    /**
     * Used to get the name of column or scope
     */
    public function getName()
    {
        return $this->name ?? '';
    }

    /**
     * Used to get the name showed on CustomFiltersModal (type of filter)
     * @return void
     */
    public function getFilterName()
    {
        return $this->getName();
    }

    /**
     * The field of a pill's editor: named by the rule's id (inline_{id}); on a page rendered before ids, by the index it
     * posted (?i); else unsuffixed.
     */
    public static function postedRuleField(string $prefix, ?string $ruleId)
    {
        foreach ([$ruleId, is_numeric(request('i')) ? (string) request('i') : null] as $suffix) {
            if ($suffix !== null && $suffix !== '' && request()->has($prefix . $suffix)) {
                return request($prefix . $suffix);
            }
        }

        return request(rtrim($prefix, '_'));
    }

    public function setAssignedRule($rule)
    {
        $this->assignedRule = $rule;

        return $this;
    }

    public function getAssignedRule()
    {
        return $this->assignedRule;
    }

    abstract public function getRuleInstance($params);

    /** @return OperatorEnum[] the operators to choose from, none for a filter without one. */
    public function operatorOptions(): array
    {
        return [];
    }

    /** [operator value => label] of operatorOptions(), for a select. */
    public function operatorLabels(): array
    {
        return collect($this->operatorOptions())->mapWithKeys(fn ($operator) => [$operator->value => __($operator->label())])->all();
    }

    public function defaultOperator(): ?OperatorEnum
    {
        return null;
    }

    /**
     * This filter's rule from stored data (StateCodec, format v2: 'op', 'value' and the rule's own keys, see
     * FilterableRule::toData()), built as the filter is declared now: a changed column or rule class applies to states
     * stored before. Throws UnusableRuleData (its reason) when the data can't be one of its rules: the rule is dropped
     * from the state and logged. The key, id and editor flag are set by the caller.
     *
     * A host filterable built on Filterable gets the stored operator and value (and the
     * rule's other data keys); override it to check them.
     */
    public function ruleFromData(array $data): FilterableRule
    {
        $params = array_diff_key($data, array_flip(['id', 't', 'key', 'op', 'editing']));
        $operator = static::storedOperator($data);

        $rule = $this->getRuleInstance(($operator ? ['operator' => $operator] : []) + $params + ['value' => null]);

        if (!$rule instanceof FilterableRule) {
            throw new UnusableRuleData('not_a_filter');
        }

        return $rule;
    }

    /** The stored operator ('op': its int value), null when none is stored. Not an operator: UnusableRuleData. */
    protected static function storedOperator(array $data): ?OperatorEnum
    {
        if (($data['op'] ?? null) === null) {
            return null;
        }

        $operator = is_int($data['op']) || (is_string($data['op']) && ctype_digit($data['op'])) ? OperatorEnum::tryFrom((int) $data['op']) : null;

        return $operator ?? throw new UnusableRuleData('invalid_operator', UnusableRuleData::describe($data['op']));
    }

    public function defaultValueParsed($val)
    {
        return $val;
    }

    // INLINE EDITION (rule pills). Off by default: a filterable opts in by overriding these.
    public function supportsInlineEdit(): bool
    {
        return false;
    }

    /** Whether Enter applies the pill editor (not when Enter already means something in the input, like a select). */
    public function inlineEnterApplies(): bool
    {
        return true;
    }

    /**
     * The input of the pill editor, named $name and prefilled with $value.
     * @param \Closure|null $onApply for inputs that apply on change (date pickers): the save interaction
     * @param bool $inForm a field of a form (the condition editor) rather than a pill: see inlineInput()
     */
    public function getInlineEditor($name, $value = null, $operator = null, $onApply = null, bool $inForm = false)
    {
        return null;
    }

    /** What the pill editor posted, cleaned. Null means no value: the filter is removed. */
    public function normalizeInlineValue($value, $operator = null)
    {
        $value = is_string($value) ? trim($value) : $value;

        return ($value === '' || $value === [] || $value === null) ? null : $value;
    }

    /** The text typed in the searchbar as this filter's rule params, or null when it can't be one. */
    public function valueFromSearchText(string $text): ?array
    {
        return null;
    }
}
