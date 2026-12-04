<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\SearchItems\Rules\Rule;

/**
 * Adds a group of rules to a query: "all" applies them one after the other (as the searchbar always did), "any" ORs
 * nested wheres. Rules inside a group run strict: a ranked full text's select and order would be lost there.
 */
final class ConditionApplier
{
    /** $context: for every rule, else each rule's own (its search service). */
    public static function apply($query, ConditionGroup $group, ?EvaluationContext $context = null)
    {
        return static::applyGroup($query, $group, $context, false);
    }

    // A pending rule leaves its query as it is, and Laravel drops an empty nested where: neither needs skipping here.
    protected static function applyGroup($query, ConditionGroup $group, ?EvaluationContext $context, bool $nested)
    {
        if ($group->match === ConditionGroup::ALL) {
            return array_reduce($group->items, fn ($query, $item) => static::applyItem($query, $item, $context, $nested), $query);
        }

        return $query->where(function ($query) use ($group, $context) {
            foreach ($group->items as $item) {
                $query->orWhere(fn ($query) => static::applyItem($query, $item, $context, true));
            }
        });
    }

    protected static function applyItem($query, Rule|ConditionGroup $item, ?EvaluationContext $context, bool $nested)
    {
        if ($item instanceof ConditionGroup) {
            return static::applyGroup($query, $item, $context, true);
        }

        if ($nested) {
            $item->evaluateWith(new StrictEvaluationContext($context ?? $item->evaluationContext()));
        } elseif ($context) {
            $item->evaluateWith($context);
        }

        return $item->query($query);
    }
}
