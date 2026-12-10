<?php

namespace Binaryk\LaravelRestify\Filters;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Repositories\Repository;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TValue
 *
 * @extends Collection<TKey, TValue>
 */
class SortCollection extends Collection
{
    /**
     * @param  iterable<array-key, mixed>  $items
     */
    public function __construct($items = [])
    {
        $unified = [];

        foreach ($items as $key => $item) {
            $queryKey = is_numeric($key) ? $item : $key;
            $definition = $item instanceof Filter
                ? $item
                : SortableFilter::make();

            if ($queryKey instanceof SortableFilter) {
                $unified[] = $queryKey;

                continue;
            }

            $definition->setColumn(
                $definition->column ?? $queryKey
            );

            $unified[] = $definition;
        }

        parent::__construct($unified);
    }

    /**
     * @return self<TKey, TValue>
     */
    public function hydrateRepository(Repository $repository): self
    {
        return $this->each(fn (Filter $filter) => $filter->setRepository($repository));
    }

    /**
     * @return self<TKey, mixed>
     */
    public function inRepository(RestifyRequest $request, Repository $repository): self
    {
        $collection = static::make($repository::sorts())->merge(
            $repository::collectRelated()->mapIntoSortable($request)
        )->merge($repository::collectFieldSorts($request, $repository));

        return $this->filter(fn (SortableFilter $filter) => $collection->contains('column', '=', $filter->column));
    }

    /**
     * @return self<TKey, mixed>
     */
    public function authorized(RestifyRequest $request): self
    {
        return $this->filter(fn (SortableFilter $filter) => $filter->authorizedToSee($request));
    }

    /**
     * @return SortCollection<TKey, SortableFilter>
     */
    public function hydrateDefinition(Repository $repository, RestifyRequest $request): SortCollection
    {
        $relatedSortables = $repository::collectRelated()->mapIntoSortable($request);

        return $this->map(function (SortableFilter $filter) use ($repository, $relatedSortables) {
            /** * @var SortableFilter $relatedSortableFilter */
            if ($relatedSortableFilter = $relatedSortables->first(fn (
                SortableFilter $relatedSortableFilter
            ) => $relatedSortableFilter->column === $filter->column)) {
                return $relatedSortableFilter->syncDirection($filter->direction());
            }

            if (! array_key_exists($filter->column, $repository::sorts())) {
                return $filter;
            }

            $definition = Arr::get($repository::sorts(), $filter->column());

            if (is_string($definition) && class_exists($definition)) {
                $definition = app($definition);
            }

            if (is_callable($definition)) {
                return $filter->usingClosure($definition);
            }

            if ($definition instanceof SortableFilter) {
                return $definition->syncDirection($filter->direction());
            }

            throw new Exception("Invalid argument to {$filter->column} sort in repository.");
        });
    }

    /**
     * @return self<TKey, mixed>
     */
    public function forEager(RestifyRequest $request): self
    {
        return $this->filter(fn (SortableFilter $filter) => $filter->hasEager())
            ->unique('column');
    }

    /**
     * @return self<TKey, SortableFilter>
     */
    public function normalize(): self
    {
        return $this
            ->each(fn (SortableFilter $filter) => $filter->syncDirection())
            ->map(fn (SortableFilter $filter) => $filter->resolveFrontendColumn());
    }

    /**
     * @return self<TKey, TValue>
     */
    public function qualifyColumns(Model $model): self
    {
        return $this->each(function (SortableFilter $filter) use ($model) {
            // Relation sorts qualify their column against the related model (in the
            // subquery/join inside SortableFilter::filter), so qualifying them to the
            // main table here would point at the wrong table.
            if ($filter->hasEager()) {
                return;
            }

            if ($filter->column() && ! str_contains($filter->column(), '.')) {
                $filter->setColumn($model->qualifyColumn($filter->column()));
            }
        });
    }

    /**
     * @param  Builder<Model>|Relation<Model, Model, mixed>  $builder
     * @return self<TKey, TValue>
     */
    public function apply(RestifyRequest $request, Builder|Relation $builder): self
    {
        return $this->each(function (SortableFilter $filter) use ($request, $builder) {
            $filter->filter($request, $builder, $filter->direction());
        });
    }
}
