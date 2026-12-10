<?php

namespace Binaryk\LaravelRestify\Filters;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Repositories\Repository;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TValue
 *
 * @extends Collection<TKey, TValue>
 */
class AdvancedFiltersCollection extends Collection
{
    /**
     * @return self<int, mixed>
     */
    public function authorized(RestifyRequest $request): self
    {
        return $this->filter(fn (Filter $filter) => $filter->authorizedToSee($request))->values();
    }

    /**
     * @return self<TKey, TValue>
     */
    public function apply(RestifyRequest $request, $query): self
    {
        return $this->each(fn (AdvancedFilter $filter) => $filter->filter($request, $query, $filter->dataObject->value));
    }

    /**
     * @return self<array-key, mixed>
     */
    public static function collectQueryFilters(RestifyRequest $request, Repository $repository): self
    {
        if (! $filters = $request->filters()) {
            return static::make([]);
        }

        $allowedFilters = $repository->collectAdvancedFilters($request);

        return static::make($filters)
            ->map(function (mixed $queryFilter) use ($allowedFilters, $request) {
                if (! is_array($queryFilter)) {
                    return null;
                }

                /** * @var AdvancedFilter $advancedFilter */
                $advancedFilter = $allowedFilters->first(fn (
                    AdvancedFilter $filter
                ) => $filter::uriKey() === data_get($queryFilter, 'key'));

                if (is_null($advancedFilter)) {
                    return null;
                }

                $advancedFilter = clone $advancedFilter;

                $key = data_get($queryFilter, 'key');
                $value = data_get($queryFilter, 'value');
                unset($queryFilter['key'], $queryFilter['value']);

                return $advancedFilter->resolve($request, $dto = new AdvancedFilterPayloadDataObject(
                    $key,
                    $value,
                    $queryFilter,
                ))
                    ->withMeta($queryFilter['meta'] ?? [])
                    ->validatePayload($request, $dto);
            })
            ->filter();
    }
}
