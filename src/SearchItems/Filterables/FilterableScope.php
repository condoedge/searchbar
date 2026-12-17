<?php

namespace Kompo\Searchbar\SearchItems\Filterables;

use Kompo\Searchbar\SearchItems\Filterables\Filterable;
use Kompo\Searchbar\SearchItems\Rules\FilterableRule;
use Kompo\Searchbar\SearchItems\Rules\ScopeRule;

/** A scope that applies as it is: no editor offers a value for its parameters. */
class FilterableScope extends Filterable
{
    protected string $scope;

    public function __construct(string $scope)
    {
        $this->scope = $scope;
    }

    public function getRuleInstance($params)
    {
        $values = $params['value'] ?? [];
        $values = !is_array($values) ? [$values] : $values;

        return new ScopeRule($this->getScope(), ...$values);
    }

    /** The scope is this filter's (never a stored name: it is called on the query), the stored params are kept. */
    public function ruleFromData(array $data): FilterableRule
    {
        $params = is_array($data['params'] ?? null) ? $data['params'] : [];

        return $this->getRuleInstance(['value' => collect($params)->filter(fn($param) => is_null($param) || is_scalar($param))->values()->all()]);
    }

    public function getScope()
    {
        return $this->scope;
    }
}