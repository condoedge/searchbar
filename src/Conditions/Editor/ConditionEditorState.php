<?php

namespace Kompo\Searchbar\Conditions\Editor;

use Kompo\Searchbar\Conditions\Condition;
use Kompo\Searchbar\Conditions\ConditionGroup;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;
use Kompo\Searchbar\Searchable\Searchable;
use Kompo\Searchbar\SearchItems\Filterables\Filterable;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\OperatorEnum;
use Kompo\Searchbar\SearchItems\Filterables\FilterableMultipleColumnText;
use Kompo\Searchbar\SearchItems\Rules\Rule;
use Kompo\Searchbar\SearchItems\Stores\StateCodec;
use Kompo\Searchbar\SearchService;

/**
 * The condition a ConditionField edits: its posted JSON, with the inputs of its rows read back into it. Rules and groups
 * are addressed by path ("" the top group, "0-2" the third item of the first group), stable within one request.
 */
final class ConditionEditorState
{
    const ACTIONS = ['sync', 'add-rule', 'add-group', 'remove'];

    protected ?array $filterables = null;

    protected function __construct(
        public readonly string $name,
        public readonly Searchable $searchable,
        protected array $data,
        public readonly bool $inSearch = false,
    ) {
    }

    /**
     * $condition: its v3 array, or null for an empty condition on $model. $inSearch: the filters of a search, without
     * the conditionFilterables(); its groups may sit one level deeper, under the search's own "all".
     */
    public static function for(string $name, string $model, ?array $condition = null, bool $inSearch = false): self
    {
        if (!StateCodec::isSearchableClass($model)) {
            throw InvalidConditionException::notACondition("{$model} is not a searchable model");
        }

        $condition ??= ['v' => Condition::VERSION, 'model' => $model, 'match' => ConditionGroup::ALL, 'rules' => []];

        if (($condition['model'] ?? null) !== $model) {
            throw InvalidConditionException::wrongModel($model, (string) ($condition['model'] ?? ''));
        }

        // Checks the shape (match values, depth) before anything reads it.
        Condition::fromData($condition, ConditionGroup::MAX_DEPTH + ($inSearch ? 1 : 0));

        return new self($name, $model::createWithContext($inSearch ? new SearchService() : SearchService::forConditions()), $condition, $inSearch);
    }

    /** The JSON posted under $name, with the row inputs posted beside it. */
    public static function fromRequest(string $name, string $model, bool $inSearch = false): self
    {
        $posted = request($name);
        $condition = is_string($posted) && $posted !== '' ? json_decode($posted, true, 32) : null;

        if ($posted !== null && $posted !== '' && !is_array($condition)) {
            throw InvalidConditionException::notACondition('not a JSON object');
        }

        return static::for($name, $model, $condition, $inSearch)->syncFromRequest();
    }

    public function data(): array
    {
        return $this->data;
    }

    public function toJson(): string
    {
        return json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** [key => Filterable] the rows can pick, in the searchable's order. */
    public function filterables(): array
    {
        return $this->filterables ??= $this->searchable->decoratedFilterables()
            ->filter(fn ($filterable) => $filterable instanceof Filterable)->all();
    }

    public function filterable(?string $key): ?Filterable
    {
        return $key === null ? null : ($this->filterables()[$key] ?? null);
    }

    // FIELD NAMES: never posted into the host's model (ConditionEditor names them with interactsWithModel false).

    public function groupField(string $path): string
    {
        return $this->prefix() . '_g' . $path . '_match';
    }

    public function ruleField(string $path, string $part): string
    {
        return $this->prefix() . '_r' . $path . '_' . $part;
    }

    protected function prefix(): string
    {
        return 'cf_' . preg_replace('/[^A-Za-z0-9_]/', '_', $this->name);
    }

    // ACTIONS

    public function apply(string $action, string $path): self
    {
        $segments = $path === '' ? [] : array_map('intval', explode('-', $path));

        match ($action) {
            'add-rule' => $this->withGroupAt($segments, fn ($group) => [...$group, $this->newRule()]),
            'add-group' => count($segments) + 1 < ConditionGroup::MAX_DEPTH
                ? $this->withGroupAt($segments, fn ($group) => [...$group, ['t' => 'group', 'match' => ConditionGroup::ANY, 'rules' => [$this->newRule()]]])
                : null,
            'remove' => $segments ? $this->withGroupAt(array_slice($segments, 0, -1), function ($group) use ($segments) {
                unset($group[$segments[count($segments) - 1]]);

                return array_values($group);
            }) : null,
            default => null,
        };

        return $this;
    }

    /** A rule waiting for its filter: it filters nothing until it gets one, and a value. */
    protected function newRule(): array
    {
        return $this->ruleOn(null);
    }

    protected function ruleOn(?string $key, ?string $id = null): array
    {
        $filterable = $this->filterable($key);

        return ['id' => $id ?? Rule::newId(), 't' => 'filter', 'key' => $key]
            + (($operator = $filterable?->defaultOperator()) ? ['op' => $operator->value] : [])
            + ($filterable instanceof FilterableMultipleColumnText ? ['columns' => array_keys($filterable->getColumnsOptions())] : [])
            + ['value' => null];
    }

    /** Applies $change to the rules of the group at $segments. */
    protected function withGroupAt(array $segments, callable $change): void
    {
        $update = function (array $node, array $segments) use (&$update, $change) {
            if (!$segments) {
                $node['rules'] = $change($node['rules'] ?? []);

                return $node;
            }

            $index = array_shift($segments);

            if (($node['rules'][$index]['t'] ?? null) === 'group') {
                $node['rules'][$index] = $update($node['rules'][$index], $segments);
            }

            return $node;
        };

        $this->data = $update($this->data, $segments);
    }

    // SYNC

    /** Reads the rows' posted inputs into the condition: a row whose filter changed starts over on the new one. */
    public function syncFromRequest(): self
    {
        $this->data = $this->syncGroup($this->data, '');

        return $this;
    }

    protected function syncGroup(array $group, string $path): array
    {
        $match = request($this->groupField($path));

        if (in_array($match, [ConditionGroup::ALL, ConditionGroup::ANY], true)) {
            $group['match'] = $match;
        }

        foreach ($group['rules'] ?? [] as $i => $item) {
            $itemPath = $path === '' ? (string) $i : $path . '-' . $i;

            $group['rules'][$i] = ($item['t'] ?? null) === 'group'
                ? $this->syncGroup($item, $itemPath)
                : $this->syncRule($item, $itemPath);
        }

        return $group;
    }

    protected function syncRule(array $rule, string $path): array
    {
        $keyField = $this->ruleField($path, 'key');

        // Not posted: the row isn't in the form (a premade rule, or a request without the rows).
        if (($rule['t'] ?? null) !== 'filter' || !request()->has($keyField)) {
            return $rule;
        }

        $key = request($keyField);

        if ($key !== ($rule['key'] ?? null) && $this->filterable($key)) {
            return $this->ruleOn($key, $rule['id'] ?? null);
        }

        $filterable = $this->filterable($rule['key'] ?? null);

        if (!$filterable) {
            return $rule;
        }

        $operator = null;

        if ($default = $filterable->defaultOperator()) {
            $posted = request($this->ruleField($path, 'op'));
            $options = $filterable->operatorOptions();
            $operator = is_numeric($posted) && in_array($candidate = OperatorEnum::tryFrom((int) $posted), $options, true)
                ? $candidate
                : (OperatorEnum::tryFrom((int) ($rule['op'] ?? 0)) ?? $default);
            $rule['op'] = $operator->value;
        }

        // None picked: the ones it had (it would search nothing).
        if ($filterable instanceof FilterableMultipleColumnText && $columns = $filterable->declaredColumns(request($this->ruleField($path, 'columns')))) {
            $rule['columns'] = $columns;
        }

        $rule['value'] = StateCodec::plain($filterable->normalizeInlineValue(request($this->ruleField($path, 'value')), $operator));

        return $rule;
    }
}
