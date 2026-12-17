<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\Conditions\Contracts\EvaluationScope;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;
use Kompo\Searchbar\Searchable\Searchable;

/**
 * A stored condition evaluated outside the searchbar: no stored state, and full text strict (every word, unranked), so
 * the caller's query gets no relevance column or order.
 */
final class ConditionEvaluationContext implements EvaluationContext
{
    public function __construct(
        protected Searchable $searchable,
        public readonly EvaluationScope $scope,
    ) {
    }

    public function searchable(): ?Searchable
    {
        return $this->searchable;
    }

    public function isStrictFullText(): bool
    {
        return true;
    }

    /** Only the scope's: never the session's current team (a job has none, and reading it can switch teams). */
    public function teamId(): ?int
    {
        return $this->scope->teamId ?? throw InvalidConditionException::needsTeam();
    }
}
