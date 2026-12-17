<?php

namespace Kompo\Searchbar\SearchItems\Rules;

use Kompo\Searchbar\Conditions\ConditionApplier;
use Kompo\Searchbar\Conditions\ConditionGroup;

/**
 * Filters of a search that must all match, or of which any must match: one rule of the state, one pill. Edited in the
 * custom filters modal.
 */
class GroupRule extends Rule
{
    public function __construct(public readonly ConditionGroup $group)
    {
    }

    public function created()
    {
        collect($this->group->items)->each(fn($item) => $item instanceof Rule ? $item->injectContext($this->searchContextService) : null);
    }

    public function decorateQuery($query)
    {
        return ConditionApplier::apply($query, $this->group, $this->evaluationContext);
    }

    /** "Email: contains gmail or (Age: ... and ...)", as plain text. */
    public function describe(): ?string
    {
        $parts = collect($this->group->items)->map(function ($item) {
            $group = $item instanceof ConditionGroup ? new self($item) : $item;
            $text = $group->describe();

            return $text && $group instanceof self && count($group->group->items) > 1 ? "({$text})" : $text;
        })->filter(fn($part) => is_string($part) && $part !== '');

        return $parts->implode(' ' . __($this->matchesAny() ? 'filter.condition-or' : 'filter.condition-and') . ' ') ?: null;
    }

    /** What makes two groups the same, whatever the ids of their rules. */
    public function toArray()
    {
        return [$this->group->match, ...array_map(fn($item) => match (true) {
            $item instanceof ConditionGroup => (new self($item))->toArray(),
            $item instanceof FilterableRule => ['key' => $item->getKeyReference()] + $item->toData(),
            default => $item->toArray(),
        }, $this->group->items)];
    }

    public function renderContent()
    {
        return _Html(e((string) $this->describe()));
    }

    public function render($index = null, $withDeleteButton = true)
    {
        $service = $this->getContext();
        $text = (string) $this->describe();

        return _RulePill(
            $this->matchesAny() ? 'filter.group-any' : 'filter.group-all',
            _Flex(
                _Link('<span class="truncate min-w-0">' . e($text) . '</span>')->class('inline-flex items-center max-w-[16rem]')->title($text)
                    ->selfGet($service->refreshTargetId() ? 'getSearchbarCustomFiltersModal' : 'getCustomFiltersModal')->inModal(),
                !$withDeleteButton ? null : _Link()->icon('x')->class('opacity-60 hover:opacity-100 hover:text-danger')->title('filter.remove')
                    ->onClick(fn($e) => $e->run('() => { window.searchbarBusy && searchbarBusy(); }')
                        && $e->post('searchstate.delete-rule', $service->stateParams(['ruleId' => $this->getId()]))->withAllFormValues()
                            ->refresh($service->refreshTargets())),
            )->class('gap-2 items-center'),
        );
    }

    protected function matchesAny(): bool
    {
        return $this->group->match === ConditionGroup::ANY;
    }
}
