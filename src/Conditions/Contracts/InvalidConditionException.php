<?php

namespace Kompo\Searchbar\Conditions\Contracts;

/**
 * A condition that can't be read or evaluated. Evaluation never goes on with part of a condition silently ignored.
 */
class InvalidConditionException extends \RuntimeException
{
    public ?ConditionValidation $validation = null;

    public static function notACondition(string $why): self
    {
        return new self('Not a condition: ' . $why);
    }

    public static function failedValidation(ConditionValidation $validation): self
    {
        $exception = new self('Condition can\'t be evaluated. ' . $validation->message());
        $exception->validation = $validation;

        return $exception;
    }

    public static function needsTeam(): self
    {
        return new self('Condition restricted to a team, evaluated without one (EvaluationScope::forTeam()).');
    }

    public static function wrongModel(string $expected, string $given): self
    {
        return new self("Condition on {$expected} applied to a query of {$given}.");
    }
}
