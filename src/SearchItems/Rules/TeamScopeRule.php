<?php

namespace Kompo\Searchbar\SearchItems\Rules;

/**
 * A scope called with the evaluation's team first (EvaluationContext::teamId()): the searchbar's current team, or the
 * team a stored condition is evaluated for. Read when the query is built, never when the rule is.
 */
class TeamScopeRule extends ScopeRule
{
    public function decorateQuery($query)
    {
        $params = $this->params;
        $this->params = [$this->evaluationContext()?->teamId(), ...$params];

        try {
            return parent::decorateQuery($query);
        } finally {
            $this->params = $params;
        }
    }
}
