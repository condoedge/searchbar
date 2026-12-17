<?php

namespace Kompo\Searchbar\Components;

use Condoedge\Utils\Kompo\Common\Modal;
use Kompo\Core\KompoAction;
use Kompo\Searchbar\Conditions\Condition;
use Kompo\Searchbar\Conditions\ConditionGroup;
use Kompo\Searchbar\Conditions\Editor\ConditionEditor;
use Kompo\Searchbar\Conditions\Editor\ConditionEditorState;
use Kompo\Searchbar\SearchItems\Stores\StateCodec;
use Kompo\Searchbar\SearchService;

/**
 * The search's filters in the condition editor (rows of field, operator and value, in all/any groups), applied together
 * by its button, and the default-rule toggles. Opened by the navbar search panel, or by a table (HasSearchbarFilters::getSearchbarCustomFiltersModal):
 * then it edits the table's state (serviceKey prop), refreshes the table (refresh_id prop) and keeps its entity.
 */
class CustomFiltersModal extends Modal
{
    use SearchStateRequestUtils;
    use SearchKomponentUtils;

    /** The posted condition: searchstate.set-condition. */
    const FIELD = 'searchbar_condition';

    public $id = SearchbarIds::CUSTOM_FILTERS;
    protected $_Title = 'filter.filters';
    public $class = 'max-w-3xl w-screen overflow-y-auto mini-scroll';
    public $style = 'max-height: 95vh';

    public function created()
    {
        // Props set by the server when the modal is built (never read from a URL: modals aren't routes).
        $this->serviceKey = $this->prop('serviceKey') ?: $this->serviceKey;

        $this->setSearchProps();

        // What the filters and toggles refresh after a change.
        $this->searchService->setRefreshTarget($this->prop('refresh_id'));
    }

    /** @deprecated refreshAfter(): the navbar's id refreshed the whole navbar. */
    protected function refreshTarget(): string
    {
        return $this->searchService->getRefreshTarget();
    }

    /**
     * What a change made here refreshes, in one request: this modal (its rows follow the state) and the komponents
     * showing the state (a table, or the navbar parts the change touches).
     */
    protected function refreshAfter(string $change = SearchService::CHANGE_RULES): array
    {
        return array_merge([SearchbarIds::CUSTOM_FILTERS], $this->searchService->refreshTargets($change));
    }

    /** Opened by a table: bound to its entity (no "Search in"), reset to its default rules. */
    protected function isForTable(): bool
    {
        return (bool) $this->prop('refresh_id');
    }

    public function headerButtons()
	{
        return _FlexEnd(
            // A table keeps its entity (back to its default rules); the navbar goes back to every entity.
            _ButtonOutlined('filter.reset-filter')->post($this->isForTable() ? 'searchstate.reset-rules' : 'searchstate.get-back', $this->searchService->stateParams())
                ->withAllFormValues()->refresh($this->refreshAfter($this->isForTable() ? SearchService::CHANGE_RULES : SearchService::CHANGE_ENTITY)),
            !$this->state->getSearchableEntity() ? null : _Button('filter.apply')->post('searchstate.set-condition', $this->searchService->stateParams())
                ->withAllFormValues()->closeModal()->refresh($this->searchService->refreshTargets()),
        )->class('gap-4');
	}

    public function body()
    {
        // A relation select of a row searching its options: Kompo boots the modal just to call
        // searchbarRelationOptions(); the rows (label queries, the selects' size check) ran on every keystroke.
        if (KompoAction::is('search-options')) {
            return _Rows();
        }

        $typeInstance = $this->state->getSearchableInstance();

        return _Rows(
            _Hidden()->name('serviceKey')->default($this->serviceKey),
            _Hidden()->name('storeKey')->default($this->storeKey),
            _Rows(
                _Rows(
                    collect($typeInstance?->getPremadeRules())->map(fn($r) => _FlexEnd(
                       $r->getToggle()->class('[&>.vlFormLabel]:w-max'),
                    ))
                ),
                $this->isForTable() ? null : _Rows(
                    $this->rowRule(
                        fn($deleteButton) => $deleteButton->post('searchstate.get-back', $this->searchService->stateParams())->withAllFormValues()
                            ->refresh($this->refreshAfter(SearchService::CHANGE_ENTITY)),
                        _Html('filter.search-in')->col('!pr-0 col-md-3'),
                        _Html()->col('col-md-3'),
                        _Select()->name('searchableEntity')->options(searchService()->getSearchables()->mapWithKeys(fn($searchable) =>
                            [$searchable => $searchable::searchableName()]
                        ))
                            ->default($this->state->getSearchableEntity())
                            // The modal too: its rows and toggles belonged to the previous entity.
                            ->onChange(fn($e) => $e->post('searchstate.select-entity', $this->searchService->stateParams())->withAllFormValues()
                                ->refresh($this->refreshAfter(SearchService::CHANGE_ENTITY)))
                            ->overModal('search-in' . \Str::random(5) . time())->config(['floatingOptions' => true])
                            ->class('!mb-0 w-full')
                            ->col('col-md-6'),
                    ),
                )->class('mb-4'),
                !$typeInstance ? null : $this->conditionEditor(get_class($typeInstance)),
            ),
        );
    }

    protected function conditionEditor(string $model)
    {
        $rules = $this->state->getCustomRules()->map(fn($rule) => StateCodec::encodeRule($rule, true))->filter()->values()->all();

        // Nothing but one group: it is the top one ("any" at the top is stored so).
        $group = count($rules) === 1 && $rules[0]['t'] === 'group' ? $rules[0] : ['match' => ConditionGroup::ALL, 'rules' => $rules];

        $state = ConditionEditorState::for(self::FIELD, $model, [
            'v' => Condition::VERSION, 'model' => $model, 'match' => $group['match'], 'rules' => $group['rules'],
        ], inSearch: true);

        if (!$rules) {
            $state->apply('add-rule', '');
        }

        return _Panel((new ConditionEditor($state))->render())->id(ConditionEditor::panelId(self::FIELD));
    }

    protected function rowRule($deleteButtonCallback, ...$inputs)
    {
        return _Flex(
            _Columns(
                ...$inputs,
            )->class('items-center w-full'),

            $deleteButtonCallback(_Link()->icon(_Sax('trash', 18))->class('text-gray-500 hover:text-danger shrink-0'))
        )->class('gap-3 items-center bg-level4 bg-opacity-40 rounded-xl p-3');
    }

    public function footer()
    {
        return null;
    }
}
