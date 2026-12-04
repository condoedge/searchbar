<?php

namespace Kompo\Searchbar\Conditions\Testing;

use Kompo\Elements\BaseElement;
use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionEvaluatorContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionFieldContract;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;

/**
 * The editor of FakeConditionEvaluator: a textarea holding the condition's JSON. Lets a host form be built and
 * submitted before the real editor exists.
 */
class FakeConditionField implements ConditionFieldContract
{
    public function __construct(protected ConditionEvaluatorContract $evaluator)
    {
    }

    public function field(string $name, string $rootModel, ?ConditionContract $value = null): BaseElement
    {
        $value ??= new FakeCondition($rootModel);

        return _Textarea($name)->name($name, false)->value(json_encode($value->toArray()));
    }

    public function read(string $name, string $rootModel): ?ConditionContract
    {
        $condition = $this->evaluator->fromArray(request($name));

        if ($condition && $condition->rootModel() !== $rootModel) {
            throw InvalidConditionException::wrongModel($rootModel, $condition->rootModel());
        }

        return $condition;
    }

    public function summary(ConditionContract $condition): BaseElement
    {
        return _Html($this->evaluator->describe($condition));
    }
}
