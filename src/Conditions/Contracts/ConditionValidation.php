<?php

namespace Kompo\Searchbar\Conditions\Contracts;

/**
 * Result of ConditionEvaluatorContract::validate().
 */
final class ConditionValidation
{
    /** $missingFilters: keys the root model no longer declares. $errors: anything else (unknown model, bad operator...). */
    public function __construct(
        public readonly array $missingFilters = [],
        public readonly array $errors = [],
    ) {
    }

    public static function valid(): self
    {
        return new self();
    }

    public function isValid(): bool
    {
        return !$this->missingFilters && !$this->errors;
    }

    /** One line for logs and the "broken" flag of a stored rule. */
    public function message(): string
    {
        return collect($this->errors)
            ->when($this->missingFilters, fn ($lines) => $lines->push('Missing filters: ' . implode(', ', $this->missingFilters)))
            ->implode(' ');
    }
}
