<?php

namespace Kompo\Searchbar\Conditions\Contracts;

/**
 * Filters of one root model joined by all/any groups. Opaque to consumers: they store it (AsCondition) and hand it back
 * to the ConditionEvaluatorContract.
 */
interface ConditionContract
{
    /** The model the condition starts from, e.g. App\Models\Crm\Person. */
    public function rootModel(): string;

    /** The stored form. ConditionEvaluatorContract::fromArray() reads it back. */
    public function toArray(): array;

    /** No filter at all: it matches every record. A stored condition (rule, trigger) must not be empty. */
    public function isEmpty(): bool;
}
