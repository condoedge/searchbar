<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\Searchable\Searchable;

/**
 * What a rule reads while it builds its query. The SearchService answers from its stored state; an evaluation outside
 * the searchbar (a job, a stored condition) passes its own (Rule::evaluateWith()).
 */
interface EvaluationContext
{
    /** The searchable whose filters the rules belong to. */
    public function searchable(): ?Searchable;

    /** Full-text rules require every word, unranked (a query sorted by its own orders). */
    public function isStrictFullText(): bool;

    /** The team "this team" rules (TeamScopeRule) restrict to. */
    public function teamId(): ?int;
}
