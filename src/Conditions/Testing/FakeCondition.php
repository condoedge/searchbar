<?php

namespace Kompo\Searchbar\Conditions\Testing;

use Kompo\Searchbar\Conditions\Contracts\ConditionContract;

/**
 * A condition of FakeConditionEvaluator: a name pointing at a closure defined in the test.
 * Stored as ['fake' => name, 'model' => root model], so it survives the AsCondition cast and a reload.
 */
final class FakeCondition implements ConditionContract
{
    public function __construct(
        public readonly string $model,
        public readonly ?string $name = null,
    ) {
    }

    public function rootModel(): string
    {
        return $this->model;
    }

    public function toArray(): array
    {
        return ['fake' => $this->name, 'model' => $this->model];
    }

    public function isEmpty(): bool
    {
        return $this->name === null;
    }
}
