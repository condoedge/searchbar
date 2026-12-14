<?php

namespace Kompo\Searchbar\Conditions\Editor;

use Kompo\Searchbar\Conditions\ConditionGroup;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\FilterableColumn;
use Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\OperatorEnum;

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
                    ->value($group['match'] ?? ConditionGroup::ALL)->class('!mb-0 w-32'),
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
        $operator = $filterable instanceof FilterableColumn
            ? (OperatorEnum::tryFrom((int) ($rule['op'] ?? 0)) ?? $filterable->getInputType()->defaultOperator())
            : null;

        return _Flex(
            $this->action(
                _Select()->name($this->state->ruleField($path, 'key'), false)
                    ->options(collect($this->state->filterables())->map(fn ($f) => __((string) $f->getFilterName()))->all())
                    ->value($rule['key'] ?? null)->placeholder('filter.condition-pick-filter')->class('!mb-0 w-48'),
                'sync', $path, 'onChange',
            ),
            !$operator ? null : $this->action(
                _Select()->name($this->state->ruleField($path, 'op'), false)
                    ->options($filterable->getInputType()->getOperatorOptionsParsed())
                    ->value($operator->value)->class('!mb-0 w-40'),
                'sync', $path, 'onChange',
            ),
            $this->valueEditor($filterable, $rule, $path, $operator),
            $remove,
        )->class('gap-2 items-center flex-wrap');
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
     * $el posts the form and $action for $path, and its answer replaces the editor. The parameters go in the query
     * string, prefixed: the host form's own fields (a "name") come in the body, which Laravel reads first.
     */
    protected function action($el, string $action, string $path, string $on = 'onClick')
    {
        $params = ['cf_name' => $this->state->name, 'cf_model' => get_class($this->state->searchable), 'cf_action' => $action, 'cf_path' => $path];

        return $el->{$on}(fn ($e) => $e->post(self::ROUTE, $params)->withAllFormValues()->inPanel(static::panelId($this->state->name)));
    }
}
