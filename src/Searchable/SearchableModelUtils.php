<?php

namespace Kompo\Searchbar\Searchable;

use Kompo\Searchbar\InjectableContextTrait;
use Kompo\Searchbar\SearchItems\Filterables\Filterable;

trait SearchableModelUtils
{
	use InjectableContextTrait;

	public static function getBaseFilterable()
	{
		if (defined(static::class . '::BASE_FILTERABLE')) {
			return static::BASE_FILTERABLE;
		}

		return 'name_filter';
	}

	public function getTableClass()
	{
		return config('searchbar.base_result_table_namespace') . '\\Search' . class_basename(static::class) . 'Table';
	}

	public final function getTableClassInstance($parameters = [])
	{
		return new ($this->getTableClass())($parameters);
	}

	public static function searchableName()
	{
		return __('filter.' . strtolower(class_basename(static::class)));
	}

	/**
	 * Filters offered to stored conditions only, never to a searchbar: they may read records the current user can't see.
	 * @return Filterable[]
	 */
	public static function conditionFilterables()
	{
		return [];
	}

    public function filterable($key): ?Filterable
	{
		return $this->decoratedFilterables()[$key] ?? null;
	}

	/** Each with this searchable's context and its own key (a select searching its options on the server names it). */
	public function decoratedFilterables()
	{
		$filterables = static::filterables() + ($this->hasContext() && $this->searchContextService->evaluatesConditions() ? static::conditionFilterables() : []);

		return collect($filterables)->map(function ($filterable, $key) {
			$filterable = $filterable->injectContext($this->searchContextService);

			return $filterable instanceof Filterable ? $filterable->setFilterKey((string) $key) : $filterable;
		});
	}


	public function decoratedSections()
	{
		return collect(static::sections())->map(function ($section) {
			return $section->injectContext($this->searchContextService);
		});
	}

	public function getInitialRules(?Searchable $searchable = null)
	{
		$searchService = $this->searchContextService ?? searchService();
		$state = $searchService->getStore()->getState();
		$searchable = $searchable ?? $state->getSearchableInstanceForResultsPanel();

		$rules = collect($searchable?->getDefaultRulesApplied() ?? []);

		if($state->getSearch()) {
			$rules->push($this->defaultFilterRule($state));
		}

		return $rules;
	}

	public function defaultFilterRule()
	{
		$searchService = $this->searchContextService ?? searchService();
		$state = $searchService->getStore()->getState();
		
		$filterable = $this->filterable(static::getBaseFilterable());

		if (!($filterable instanceof \Kompo\Searchbar\SearchItems\Filterables\FilterableColumn\FilterableColumn)) {
			throw new \Exception('The base filterable must be a FilterableColumn');
		}

		$defaultSearchRule = ($filterable->getRuleInstance([
			'value' => $state->getSearch(),
		]))->setKeyReference(static::getBaseFilterable())->injectContext($this->searchContextService);

		return $defaultSearchRule;
	}

	public function premadeRules()
	{
		return [];
	}

	public final function getPremadeRules()
	{
		return collect($this->premadeRules())->map(function ($rule) {
			return $rule->injectContext($this->searchContextService);
		});
	}

	public final function getDefaultRulesApplied()
	{
		return $this->getPremadeRules()->filter(fn($r) => $r->isDefault());
	}

	public static function baseSearchQuery()
	{
		return static::query();
	}

	public function getEagerRelationsKeys()
	{
		return [];
	}
}