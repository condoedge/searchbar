<?php

namespace Kompo\Searchbar\Conditions\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The only way a consumer reads or evaluates a condition. SQL only: matches() is apply() limited to one record.
 */
interface ConditionEvaluatorContract
{
    /** [model class => label] the models a condition may start from. */
    public function rootModels(): array;

    /**
     * Its array form, or that array as JSON; null or '' gives null. Unknown filters still load (see validate()).
     * @throws InvalidConditionException when the data is not a condition at all.
     */
    public function fromArray(array|string|null $data): ?ConditionContract;

    /** Never drops anything: lists what can't be evaluated anymore. */
    public function validate(ConditionContract $condition): ConditionValidation;

    /**
     * Adds the condition to a query of its root model; an empty one leaves it unchanged. It only narrows $query:
     * scope $query to the records the caller may see (its team, its hierarchy) first.
     * @throws InvalidConditionException when validate() fails or the query is on another model.
     */
    public function apply(Builder $query, ConditionContract $condition, EvaluationScope $scope): Builder;

    /**
     * apply() on the record's own model query, limited to its key.
     * @throws InvalidConditionException same cases as apply().
     */
    public function matches(Model $model, ConditionContract $condition, EvaluationScope $scope): bool;

    /** Plain text of the condition in the current locale, for catalogs and logs. */
    public function describe(ConditionContract $condition): string;
}
