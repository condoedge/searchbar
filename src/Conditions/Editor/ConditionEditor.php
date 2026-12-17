<?php

namespace Kompo\Searchbar\Conditions\Editor;

use Kompo\Searchbar\Conditions\ConditionGroup;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\OperatorEnum;
use Kompo\Searchbar\SearchItems\Filterables\FilterableMultipleColumnText;

/**
 * The elements of a ConditionField: the condition's JSON in a hidden field, and its groups and rows. A change of filter,
 * operator or structure posts the form to the condition-field route, which renders them again into the field's panel.
 */
final class ConditionEditor
{
    const ROUTE = 'searchbar.condition-field';

    public function __construct(protected ConditionEditorState $state)
    {
    }

    public static function panelId(string $name): string
    {
        return 'condition-field-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $name);
    }

    public function render()
    {
        return _Rows(
            _Hidden()->name($this->state->name, false)->value($this->state->toJson()),
            $this->group($this->state->data(), '', 1),
        )->class('gap-2');
    }

    protected function group(array $group, string $path, int $depth)
    {
        $items = collect($group['rules'] ?? [])->map(function ($item, $i) use ($path, $depth) {
            $itemPath = $path === '' ? (string) $i : $path . '-' . $i;

            return ($item['t'] ?? null) === 'group'
                ? $this->group($item, $itemPath, $depth + 1)->class('border-l-2 border-greenmain/40 pl-4 ml-1')
                : $this->rule($item, $itemPath);
        });

        return _Rows(
            _Flex(
                _Html('filter.condition-match')->class('text-sm text-gray-700'),
                _Select()->name($this->state->groupField($path), false)
                    ->options([ConditionGroup::ALL => __('filter.condition-match-all'), ConditionGroup::ANY => __('filter.condition-match-any')])
                    ->value($group['match'] ?? ConditionGroup::ALL)->class('!mb-0 w-32')->config(['floatingOptions' => true]),
                _Html('filter.condition-of-rules')->class('text-sm text-gray-700'),
                $path === '' ? null : $this->action(_Link()->icon('x')->class('ml-auto text-gray-500 hover:text-danger')->title('filter.condition-remove-group'), 'remove', $path),
            )->class('gap-2 items-center flex-wrap'),
            _Rows(...$items->all())->class('gap-2'),
            _Flex(
                $this->action(_Link('filter.condition-add-rule')->icon('plus')->class('text-sm text-greenmain'), 'add-rule', $path),
                $depth < ConditionGroup::MAX_DEPTH
                    ? $this->action(_Link('filter.condition-add-group')->icon('plus')->class('text-sm text-greenmain'), 'add-group', $path)
                    : null,
            )->class('gap-4'),
        )->class('gap-2');
    }

    protected function rule(array $rule, string $path)
    {
        $remove = $this->action(_Link()->icon('x')->class('text-gray-500 hover:text-danger')->title('filter.remove'), 'remove', $path);

        // A premade rule ("Active", "In this team") keeps its place; the editor only offers filters.
        if (($rule['t'] ?? null) !== 'filter') {
            return _Flex(_Html((string) ($rule['key'] ?? ''))->class('text-sm'), $remove)->class('gap-2 items-center');
        }

        $filterable = $this->state->filterable($rule['key'] ?? null);
        $operator = ($default = $filterable?->defaultOperator()) ? (OperatorEnum::tryFrom((int) ($rule['op'] ?? 0)) ?? $default) : null;

        return _Flex(
            $this->syncsRow(
                _Select()->name($this->state->ruleField($path, 'key'), false)
                    ->options(collect($this->state->filterables())->map(fn ($f) => __((string) $f->getFilterName()))->all())
                    ->value($rule['key'] ?? null)->placeholder('filter.condition-pick-filter')->class('!mb-0 w-48')->config(['floatingOptions' => true]),
                $path, 1,
            ),
            !$operator ? null : $this->syncsRow(
                _Select()->name($this->state->ruleField($path, 'op'), false)
                    ->options($filterable->operatorLabels())
                    ->value($operator->value)->class('!mb-0 w-40')->config(['floatingOptions' => true]),
                $path, 2,
            ),
            $this->valueEditor($filterable, $rule, $path, $operator),
            !$filterable instanceof FilterableMultipleColumnText ? null : $filterable->getSelectColumnOptions()
                ->name($this->state->ruleField($path, 'columns'), false)->value($rule['columns'] ?? [])
                ->placeholder('filter.condition-pick-columns')->class('!mb-0 w-64'),
            $remove,
            _Spinner('w-4 h-4', 'text-greenmain')->class('hidden'),
        )->id($this->rowId($path))->class('gap-2 items-center flex-wrap');
    }

    protected function valueEditor($filterable, array $rule, string $path, ?OperatorEnum $operator)
    {
        if (!$filterable?->supportsInlineEdit()) {
            return null;
        }

        $editor = $filterable->getInlineEditor($this->state->ruleField($path, 'value'), $rule['value'] ?? null, $operator, inForm: true);

        // A relation select searching on the server asks the host komponent (HasConditionField), which needs the model.
        if ($editor && is_array($payload = $editor->config('ajaxPayload'))) {
            $editor->config(['ajaxPayload' => $payload + ['searchbar_condition_model' => get_class($this->state->searchable)]]);
        }

        return $editor;
    }

    /**
     * $select's change renders the row again: until then its fields after the $position-th fade and a spinner takes the
     * place of "remove". Undone after 10 s: a failed request leaves the row as it is.
     */
    protected function syncsRow($select, string $path, int $position)
    {
        $select->onChange(fn ($e) => $e->run('() => {
            const row = document.getElementById("' . $this->rowId($path) . '"), cells = [...row.children], [remove, spinner] = cells.slice(-2);
            const loading = (on) => {
                row.classList.toggle("pointer-events-none", on);
                cells.slice(' . $position . ', -2).forEach((cell) => cell.classList.toggle("opacity-50", on));
                remove.classList.toggle("hidden", on);
                spinner.classList.toggle("hidden", !on);
            };
            loading(true);
            setTimeout(() => loading(false), 10000);
        }'));

        return $this->action($select, 'sync', $path, 'onChange');
    }

    protected function rowId(string $path): string
    {
        return static::panelId($this->state->name) . '-row-' . $path;
    }

    /**
     * $el posts the form and $action for $path, and its answer replaces the editor. The parameters go in the query
     * string, prefixed: the host form's own fields (a "name") come in the body, which Laravel reads first.
     */
    protected function action($el, string $action, string $path, string $on = 'onClick')
    {
        $params = ['cf_name' => $this->state->name, 'cf_model' => get_class($this->state->searchable), 'cf_action' => $action, 'cf_path' => $path]
            + ($this->state->inSearch ? ['cf_search' => 1] : []);

        return $el->{$on}(fn ($e) => $e->post(self::ROUTE, $params)->withAllFormValues()->inPanel(static::panelId($this->state->name)));
    }
}
