<?php

namespace Kompo\Searchbar\SearchItems\Filterables;

use Kompo\Searchbar\SearchItems\Filterables\Filterable;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\FilterableColumnTypeEnum;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\OperatorEnum;
use Kompo\Searchbar\SearchItems\Rules\FilterableRule;
use Kompo\Searchbar\SearchItems\Rules\MultipleColumnTextRule;
use Kompo\Searchbar\SearchItems\Rules\UnusableRuleData;

class FilterableMultipleColumnText extends Filterable
{
    use AcceptFullTextSearch;

    protected array $columnsOptions;

    public function __construct(array $columnsOptions)
    {
        $this->columnsOptions = $columnsOptions;
    }

    public function operatorOptions(): array
    {
        return FilterableColumnTypeEnum::TEXT->operatorOptions();
    }

    public function defaultOperator(): ?OperatorEnum
    {
        return FilterableColumnTypeEnum::TEXT->defaultOperator();
    }

    /** Those of $columns it declares: they are written into the SQL (MATCH(...) with full-text search). */
    public function declaredColumns($columns): array
    {
        return collect((array) $columns)->filter(fn($column) => is_string($column) && array_key_exists($column, $this->columnsOptions))->values()->all();
    }

    // INLINE EDITION (rule pills): the searched text
    public function supportsInlineEdit(): bool
    {
        return true;
    }

    public function getInlineEditor($name, $value = null, $operator = null, $onApply = null, bool $inForm = false)
    {
        return FilterableColumnTypeEnum::TEXT->inlineInput($name, $onApply, is_array($value) ? null : $value, inForm: $inForm);
    }

    public function normalizeInlineValue($value, $operator = null)
    {
        return FilterableColumnTypeEnum::TEXT->normalizeValue($value, OperatorEnum::EQUALS_TO);
    }

    // GETTERS
    public function getColumnsOptions()
    {
        return $this->columnsOptions;
    }

    public function getSelectColumnOptions()
    {
        return _MultiSelect()->options(collect($this->columnsOptions)->mapWithKeys(fn($column, $i) => [$i => __($column)])->toArray())->config(['floatingOptions' => true]);
    }

    public function getRuleInstance($params)
    {
        return new MultipleColumnTextRule($this->declaredColumns($params['columns'] ?? []), $params['operator'], $params['value'] ?? null);
    }

    /**
     * A text operator (none stored: the default), the stored columns still declared (none left: unusable, it would
     * search nothing), the value as text (a list of words stored by older forms stays one: searched joined).
     */
    public function ruleFromData(array $data): FilterableRule
    {
        $operator = static::storedOperator($data) ?? FilterableColumnTypeEnum::TEXT->defaultOperator();

        if (!in_array($operator, FilterableColumnTypeEnum::TEXT->operatorOptions(), true)) {
            throw new UnusableRuleData('invalid_operator', $operator->name);
        }

        $value = $data['value'] ?? null;
        $value = is_array($value)
            ? (collect($value)->flatten()->filter(fn($v) => is_scalar($v) && trim((string) $v) !== '')->map(fn($v) => trim((string) $v))->values()->all() ?: null)
            : $this->normalizeInlineValue(is_scalar($value) ? (string) $value : null);

        $rule = $this->getRuleInstance(['columns' => is_array($data['columns'] ?? null) ? $data['columns'] : [], 'operator' => $operator, 'value' => $value]);

        if (!$rule->getColumns()) {
            throw new UnusableRuleData('invalid_columns', UnusableRuleData::describe($data['columns'] ?? null));
        }

        return $rule;
    }
}