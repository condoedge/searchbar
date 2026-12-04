<?php

namespace Kompo\Searchbar\Conditions;

use Kompo\Searchbar\Components\SearchKomponentUtils;
use Kompo\Searchbar\SearchItems\Stores\StateCodec;
use Kompo\Searchbar\SearchService;

/**
 * For a komponent showing a ConditionField: its relation selects search their options on the server through it.
 */
trait HasConditionField
{
    public function searchbarRelationOptions($search = null)
    {
        $model = request('searchbar_condition_model');
        $key = request('searchbar_filter');

        if (!StateCodec::isSearchableClass($model) || !is_string($key) || $key === '') {
            return [];
        }

        $searchable = $model::createWithContext(new SearchService('conditions'));

        return SearchKomponentUtils::relationOptionsOf($searchable->filterable($key), $search);
    }
}
