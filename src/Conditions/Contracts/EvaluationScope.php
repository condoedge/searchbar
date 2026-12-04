<?php

namespace Kompo\Searchbar\Conditions\Contracts;

/**
 * The team a condition is evaluated for, given by the caller and never read from the session: a compliance run or a
 * trigger happens in a job, with no current team. No row security applies in a job: the caller's base query decides
 * which records are seen (its team, or its hierarchy), the condition only narrows it.
 */
final class EvaluationScope
{
    public function __construct(public readonly ?int $teamId)
    {
    }

    public static function forTeam(int $teamId): self
    {
        return new self($teamId);
    }
}
