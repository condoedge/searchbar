<?php

namespace Kompo\Searchbar\Conditions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionEvaluatorContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionValidation;
use Kompo\Searchbar\Conditions\Contracts\EvaluationScope;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;
use Kompo\Searchbar\Searchable\Searchable;
use Kompo\Searchbar\SearchItems\Rules\FilterableRule;
use Kompo\Searchbar\SearchItems\Rules\PremadeRuleWrapper;
use Kompo\Searchbar\SearchItems\Rules\TeamScopeRule;
use Kompo\Searchbar\SearchItems\Stores\StateCodec;
use Kompo\Searchbar\SearchService;

/**
 * Evaluates stored conditions with the searchbar's own filters: each rule is rebuilt through its root model's current
 * filterables and premade rules, so a condition always means what the same pills mean in the searchbar.
 */
class SearchbarConditionEvaluator implements ConditionEvaluatorContract
{
    public function rootModels(): array
    {
        return searchService()->getSearchables()->mapWithKeys(fn ($searchable) => [$searchable => $searchable::searchableName()])->all();
    }

    public function fromArray(array|string|null $data): ?ConditionContract
    {
        if ($data === null || $data === '') {
            return null;
        }

        if (is_string($data)) {
            $data = strlen($data) <= StateCodec::maxBytes() ? json_decode($data, true, 32) : null;
        }

        if (!is_array($data)) {
            throw InvalidConditionException::notACondition('not a JSON object');
        }

        return Condition::fromData($data);
    }

    public function validate(ConditionContract $condition): ConditionValidation
    {
        return $this->build($this->own($condition))[1];
    }

    public function apply(Builder $query, ConditionContract $condition, EvaluationScope $scope): Builder
    {
        $condition = $this->own($condition);
        [$group, $validation, $searchable] = $this->build($condition);

        if (!$validation->isValid()) {
            throw InvalidConditionException::failedValidation($validation);
        }

        if (!$query->getModel() instanceof ($condition->rootModel())) {
            throw InvalidConditionException::wrongModel($condition->rootModel(), get_class($query->getModel()));
        }

        return ConditionApplier::apply($query, $group, new ConditionEvaluationContext($searchable, $scope));
    }

    public function matches(Model $model, ConditionContract $condition, EvaluationScope $scope): bool
    {
        return $this->apply($model->newQuery()->whereKey($model->getKey()), $condition, $scope)->exists();
    }

    public function describe(ConditionContract $condition): string
    {
        [$group, $validation] = $this->build($this->own($condition));

        $text = $group ? $this->describeGroup($group) : '';

        if ($validation->missingFilters) {
            $text = trim($text . ' ' . __('filter.condition-missing', ['filters' => implode(', ', $validation->missingFilters)]));
        }

        return $text !== '' ? $text : __('filter.condition-no-filter');
    }

    protected function describeGroup(ConditionGroup $group, bool $nested = false): string
    {
        $parts = collect($group->items)
            ->map(fn ($item) => $item instanceof ConditionGroup ? $this->describeGroup($item, true) : $item->describe())
            ->filter(fn ($part) => is_string($part) && $part !== '');

        $text = $parts->implode(' ' . __($group->match === ConditionGroup::ANY ? 'filter.condition-or' : 'filter.condition-and') . ' ');

        return $nested && $parts->count() > 1 ? "({$text})" : $text;
    }

    /** A condition of another evaluator (a fake's) is read again from its stored form. */
    protected function own(ConditionContract $condition): Condition
    {
        return $condition instanceof Condition ? $condition : Condition::fromData($condition->toArray());
    }

    /** [ConditionGroup|null, ConditionValidation, Searchable|null] of $condition rebuilt with its model's filters. */
    protected function build(Condition $condition): array
    {
        $model = $condition->rootModel();

        if (!StateCodec::isSearchableClass($model)) {
            return [null, new ConditionValidation([], ["Unknown model {$model}."]), null];
        }

        // A searchable hands its filterables a search service: one of its own, whose stored state no rule reads.
        $searchable = $model::createWithContext(new SearchService('conditions'));
        $missing = [];
        $errors = [];

        $group = $this->buildGroup($condition->match(), $condition->rules(), $searchable, $missing, $errors);

        return [$group, new ConditionValidation(array_values(array_unique($missing)), $errors), $searchable];
    }

    protected function buildGroup(string $match, array $items, Searchable $searchable, array &$missing, array &$errors): ConditionGroup
    {
        $built = [];

        foreach ($items as $item) {
            if (($item['t'] ?? null) === 'group') {
                $built[] = $this->buildGroup($item['match'], $item['rules'], $searchable, $missing, $errors);

                continue;
            }

            // A row still waiting for its filter (the editor's new row) filters nothing, as a row without a value.
            if (($item['t'] ?? null) === 'filter' && blank($item['key'] ?? null)) {
                continue;
            }

            [$rules, $dropped] = StateCodec::rebuildRulesFor([$item], $searchable);

            foreach ($dropped as $drop) {
                if (in_array($drop['reason'] ?? null, ['unknown_filter', 'unknown_premade'], true)) {
                    $missing[] = (string) ($drop['key'] ?? '?');
                } else {
                    $errors[] = trim(($drop['key'] ?? '?') . ': ' . ($drop['reason'] ?? 'error') . ' ' . ($drop['detail'] ?? ''));
                }
            }

            foreach ($rules as $rule) {
                // Some models' team scopes read the session's team whatever they are given: in a job, that switches or
                // creates a team. The caller's base query restricts to the team instead.
                if ($rule instanceof PremadeRuleWrapper && $rule->getRule() instanceof TeamScopeRule) {
                    $errors[] = ($item['key'] ?? '?') . ': a team restriction is not stored in a condition (scope the base query)';

                    continue;
                }

                $built[] = $rule instanceof FilterableRule ? $rule->setSearchable($searchable) : $rule;
            }
        }

        return new ConditionGroup($match, $built);
    }
}
