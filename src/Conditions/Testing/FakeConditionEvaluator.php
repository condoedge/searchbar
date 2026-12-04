<?php

namespace Kompo\Searchbar\Conditions\Testing;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionEvaluatorContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionFieldContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionValidation;
use Kompo\Searchbar\Conditions\Contracts\EvaluationScope;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;

/**
 * The evaluator for consumer tests: a condition is a named closure on the query (define()), so they run real SQL.
 * A name never defined still loads but is invalid: a stored condition whose filter disappeared.
 */
class FakeConditionEvaluator implements ConditionEvaluatorContract
{
    /** @var array<string, array{model: string, apply: Closure, description: string}> */
    protected array $definitions = [];

    /** $rootModels: [model class => label] offered besides the defined conditions' models. */
    public function __construct(protected array $rootModels = [])
    {
    }

    /** Binds a new fake evaluator, and the fake editor field, in the container. */
    public static function install(array $rootModels = []): static
    {
        app()->instance(ConditionEvaluatorContract::class, $fake = new static($rootModels));
        app()->instance(ConditionFieldContract::class, new FakeConditionField($fake));

        return $fake;
    }

    /** @param  Closure(Builder, EvaluationScope): mixed  $apply  Adds the condition's constraints to the query. */
    public function define(string $name, string $model, Closure $apply, ?string $description = null): FakeCondition
    {
        $this->definitions[$name] = ['model' => $model, 'apply' => $apply, 'description' => $description ?? $name];
        $this->rootModels[$model] ??= class_basename($model);

        return new FakeCondition($model, $name);
    }

    public function empty(string $model): FakeCondition
    {
        return new FakeCondition($model);
    }

    public function rootModels(): array
    {
        return $this->rootModels;
    }

    public function fromArray(array|string|null $data): ?ConditionContract
    {
        if ($data === null || $data === '') {
            return null;
        }

        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if (!is_array($data) || !array_key_exists('fake', $data) || !is_string($data['model'] ?? null)) {
            throw InvalidConditionException::notACondition('expected {"fake": name, "model": class}');
        }

        return new FakeCondition($data['model'], $data['fake']);
    }

    public function validate(ConditionContract $condition): ConditionValidation
    {
        $errors = class_exists($condition->rootModel()) ? [] : ["Unknown model {$condition->rootModel()}."];

        if ($condition->isEmpty()) {
            return new ConditionValidation([], $errors);
        }

        $definition = $this->definitions[$condition->name] ?? null;

        if (!$definition) {
            return new ConditionValidation([$condition->name], $errors);
        }

        if ($definition['model'] !== $condition->rootModel()) {
            $errors[] = "{$condition->name} is defined on {$definition['model']}.";
        }

        return new ConditionValidation([], $errors);
    }

    public function apply(Builder $query, ConditionContract $condition, EvaluationScope $scope): Builder
    {
        $validation = $this->validate($condition);

        if (!$validation->isValid()) {
            throw InvalidConditionException::failedValidation($validation);
        }

        if (!$query->getModel() instanceof ($condition->rootModel())) {
            throw InvalidConditionException::wrongModel($condition->rootModel(), get_class($query->getModel()));
        }

        if ($condition->isEmpty()) {
            return $query;
        }

        // Nested, so an OR inside the closure can't escape the caller's own constraints.
        return $query->where(fn (Builder $q) => ($this->definitions[$condition->name]['apply'])($q, $scope));
    }

    public function matches(Model $model, ConditionContract $condition, EvaluationScope $scope): bool
    {
        return $this->apply($model->newQuery()->whereKey($model->getKey()), $condition, $scope)->exists();
    }

    public function describe(ConditionContract $condition): string
    {
        if ($condition->isEmpty()) {
            return 'All ' . class_basename($condition->rootModel());
        }

        return $this->definitions[$condition->name]['description'] ?? "Missing: {$condition->name}";
    }
}
