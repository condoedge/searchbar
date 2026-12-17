<?php

namespace Kompo\Searchbar\Conditions\Contracts;

use Kompo\Elements\BaseElement;

/**
 * The condition editor a host form embeds, and its read-only summary. The host reads the posted condition with read():
 * the field never fills the model itself.
 */
interface ConditionFieldContract
{
    /** Posts the condition under $name; read it back with read(). */
    public function field(string $name, string $rootModel, ?ConditionContract $value = null): BaseElement;

    /**
     * The condition the field posted under $name, with what was typed since its last change. Null when not posted.
     * @throws InvalidConditionException when it isn't a condition on $rootModel.
     */
    public function read(string $name, string $rootModel): ?ConditionContract;

    /** The condition as shown when not editing it (the "formula" card). */
    public function summary(ConditionContract $condition): BaseElement;
}
