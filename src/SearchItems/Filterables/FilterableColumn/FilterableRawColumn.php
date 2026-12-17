<?php

namespace Kompo\Searchbar\SearchItems\Filterables\FilterableColumn;

class FilterableRawColumn extends FilterableColumn
{
    /** A calculated value, a count mostly, always has one: allowEmpty() when it can be null. */
    protected bool $allowsEmpty = false;

    public function getRuleInstance($params)
    {
        return $this->getInputType()->getRuleInstance(array_merge([
            'column' => \DB::raw($this->getColumn()),
            'operator' => $this->getInputType()->defaultOperator(),
        ], $params));
    }
}