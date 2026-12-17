<?php

namespace Kompo\Searchbar\Conditions;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Kompo\Searchbar\Conditions\Contracts\ConditionContract;
use Kompo\Searchbar\Conditions\Contracts\ConditionEvaluatorContract;
use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;

/**
 * A JSON column holding a condition. Reading never validates: a condition whose filters disappeared still loads, so
 * its owner can be flagged as broken instead of failing to load.
 */
class AsCondition implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes): ?ConditionContract
    {
        return static::evaluator()->fromArray($value);
    }

    public function set($model, string $key, $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!$value instanceof ConditionContract) {
            // A posted JSON string or an array: only a real condition is ever stored.
            $value = static::evaluator()->fromArray($value)
                ?? throw InvalidConditionException::notACondition("empty value for {$key}");
        }

        return json_encode($value->toArray(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    protected static function evaluator(): ConditionEvaluatorContract
    {
        return app(ConditionEvaluatorContract::class);
    }
}
