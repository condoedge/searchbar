<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\SearchItems\Rules\Rule;

/**
 * Rules and groups that must all match, or of which any must match. Nested at most MAX_DEPTH levels.
 */
final class ConditionGroup
{
    const ALL = 'all';
    const ANY = 'any';
    const MAX_DEPTH = 3;

    /** @param  array<Rule|ConditionGroup>  $items */
    public function __construct(
        public readonly string $match = self::ALL,
        public readonly array $items = [],
    ) {
        if (!in_array($match, [self::ALL, self::ANY], true)) {
            throw new \InvalidArgumentException("Unknown match {$match}.");
        }
    }

    public static function all(Rule|ConditionGroup ...$items): self
    {
        return new self(self::ALL, $items);
    }

    public static function any(Rule|ConditionGroup ...$items): self
    {
        return new self(self::ANY, $items);
    }
}
