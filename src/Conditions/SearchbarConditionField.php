<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Elements\BaseElement;
use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionEvaluatorContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionFieldContract;
use Kompo\Searchbar\Conditions\Editor\ConditionEditor;
use Kompo\Searchbar\Conditions\Editor\ConditionEditorState;

/**
 * The condition editor of the searchbar's own filters, edited inline: rows of filter, operator and value, in all/any
 * groups. A host komponent showing it uses HasConditionField (relation selects search through it).
 */
class SearchbarConditionField implements ConditionFieldContract
{
    public function __construct(protected ConditionEvaluatorContract $evaluator)
    {
    }

    public function field(string $name, string $rootModel, ?ConditionContract $value = null): BaseElement
    {
        $state = ConditionEditorState::for($name, $rootModel, $value?->toArray());

        return _Panel((new ConditionEditor($state))->render())->id(ConditionEditor::panelId($name));
    }

    public function read(string $name, string $rootModel): ?ConditionContract
    {
        if (!request()->has($name)) {
            return null;
        }

        return $this->evaluator->fromArray(ConditionEditorState::fromRequest($name, $rootModel)->data());
    }

    public function summary(ConditionContract $condition): BaseElement
    {
        return _Html(e($this->evaluator->describe($condition)))->class('text-sm');
    }
}
