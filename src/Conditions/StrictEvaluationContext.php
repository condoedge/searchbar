<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\Searchable\Searchable;

/**
 * Another context with full text strict: every word required, no relevance column or order.
 */
final class StrictEvaluationContext implements EvaluationContext
{
    public function __construct(protected ?EvaluationContext $context)
    {
    }

    public function searchable(): ?Searchable
    {
        return $this->context?->searchable();
    }

    public function isStrictFullText(): bool
    {
        return true;
    }

    public function teamId(): ?int
    {
        return $this->context?->teamId();
    }
}
