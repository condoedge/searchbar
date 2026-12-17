<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\OperatorEnum;
use Kompo\Searchbar\SearchItems\Stores\StateCodec;

/**
 * A stored condition, as data: {"v":3,"model":class,"match":"all|any","rules":[rule or group...]}. A rule is a stored
 * searchbar rule (StateCodec); a group is {"t":"group","match":...,"rules":[...]}. Rebuilt into rules when evaluated.
 */
final class Condition implements ConditionContract
{
    const VERSION = 3;

    protected function __construct(
        protected string $model,
        protected string $match,
        protected array $rules,
    ) {
    }

    /**
     * v3 data, or a v2 searchbar state (a saved search: its entity, its rules and its text as the base filter).
     * @throws InvalidConditionException on anything else, or groups malformed or nested deeper than $maxDepth.
     */
    public static function fromData(array $data, int $maxDepth = ConditionGroup::MAX_DEPTH): self
    {
        if (($data['v'] ?? null) === StateCodec::VERSION) {
            return static::fromState($data);
        }

        if (($data['v'] ?? null) !== self::VERSION || !is_string($data['model'] ?? null) || $data['model'] === '') {
            throw InvalidConditionException::notACondition('expected {"v":3,"model":...}');
        }

        $match = $data['match'] ?? ConditionGroup::ALL;
        static::checkGroup($match, $data['rules'] ?? [], $maxDepth);

        return new self($data['model'], $match, array_values($data['rules'] ?? []));
    }

    protected static function fromState(array $state): self
    {
        $model = $state['entity'] ?? null;

        if (!is_string($model) || $model === '') {
            throw InvalidConditionException::notACondition('a searchbar state without an entity');
        }

        $rules = is_array($state['rules'] ?? null) ? array_values($state['rules']) : [];
        $search = is_scalar($state['search'] ?? null) ? trim((string) $state['search']) : '';

        if ($search !== '' && StateCodec::isSearchableClass($model)) {
            $rules[] = ['t' => 'filter', 'key' => $model::getBaseFilterable(), 'value' => $search];
        }

        static::checkGroup(ConditionGroup::ALL, $rules, ConditionGroup::MAX_DEPTH);

        return new self($model, ConditionGroup::ALL, $rules);
    }

    /** $levels: how many levels of groups may still start here, this one included. */
    protected static function checkGroup($match, $rules, int $levels): void
    {
        if (!in_array($match, [ConditionGroup::ALL, ConditionGroup::ANY], true) || !is_array($rules)) {
            throw InvalidConditionException::notACondition('a group needs a match (all, any) and rules');
        }

        if ($levels < 1) {
            throw InvalidConditionException::notACondition('too many nested groups');
        }

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                throw InvalidConditionException::notACondition('a rule must be an object');
            }

            if (($rule['t'] ?? null) === 'group') {
                static::checkGroup($rule['match'] ?? null, $rule['rules'] ?? null, $levels - 1);
            }
        }
    }

    public function rootModel(): string
    {
        return $this->model;
    }

    public function match(): string
    {
        return $this->match;
    }

    /** The stored rules and groups of the top level. */
    public function rules(): array
    {
        return $this->rules;
    }

    public function toArray(): array
    {
        return ['v' => self::VERSION, 'model' => $this->model, 'match' => $this->match, 'rules' => $this->rules];
    }

    public function isEmpty(): bool
    {
        return !static::hasRule($this->rules);
    }

    protected static function hasRule(array $rules): bool
    {
        foreach ($rules as $rule) {
            $filters = match ($rule['t'] ?? null) {
                'group' => static::hasRule($rule['rules'] ?? []),
                'filter' => !static::isBlank($rule['value'] ?? null) || static::filtersWithoutValue($rule),
                default => true,
            };

            if ($filters) {
                return true;
            }
        }

        return false;
    }

    protected static function filtersWithoutValue(array $rule): bool
    {
        $operator = is_numeric($rule['op'] ?? null) ? OperatorEnum::tryFrom((int) $rule['op']) : null;

        return $operator !== null && !$operator->needsValue();
    }

    /** No value yet (a row just added, a range emptied): it filters nothing, as ColumnRule::isPendingValue(). */
    protected static function isBlank($value): bool
    {
        $blank = fn ($v) => $v === null || (is_string($v) && trim($v) === '');

        return is_array($value) ? collect($value)->every($blank) : $blank($value);
    }
}
