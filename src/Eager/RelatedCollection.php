<?php

namespace Binaryk\LaravelRestify\Eager;

use Binaryk\LaravelRestify\Fields\BelongsTo;
use Binaryk\LaravelRestify\Fields\BelongsToMany;
use Binaryk\LaravelRestify\Fields\Contracts\Sortable;
use Binaryk\LaravelRestify\Fields\EagerField;
use Binaryk\LaravelRestify\Fields\Field;
use Binaryk\LaravelRestify\Fields\HasOne;
use Binaryk\LaravelRestify\Fields\MorphToMany;
use Binaryk\LaravelRestify\Filters\SortableFilter;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Concerns\HasMcpTools;
use Binaryk\LaravelRestify\Repositories\Repository;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TValue
 *
 * @extends Collection<TKey, TValue>
 */
class RelatedCollection extends Collection
{
    /**
     * @return self<array-key, mixed>
     */
    public function intoAssoc(): self
    {
        return $this->mapWithKeys(function ($value, $key) {
            $mapKey = is_numeric($key) ? $value : $key;

            if ($value instanceof EagerField) {
                $mapKey = (is_numeric($key) || empty($key)) ? $value->getAttribute() : $key;
            }

            return [
                $mapKey => $value,
            ];
        });
    }

    public function forEager(RestifyRequest $request): self
    {
        return $this
            ->filter(fn ($value, $key) => $value instanceof EagerField)
            ->filter(fn (Field $field) => $field->authorize($request))
            ->unique('attribute');
    }

    public function forManyToManyRelations(RestifyRequest $request): self
    {
        return $this->filter(function ($field) {
            return $field instanceof BelongsToMany || $field instanceof MorphToMany;
        })->filter(fn (EagerField $field) => $field->authorize($request));
    }

    public function forBelongsToRelations(RestifyRequest $request): self
    {
        return $this->filter(function ($field) {
            return $field instanceof BelongsTo;
        })->filter(fn (EagerField $field) => $field->authorize($request));
    }

    public function mapIntoSortable(RestifyRequest $request): self
    {
        return $this
            ->filter(fn ($key) => $key instanceof Sortable)
            ->filter(fn (Sortable $field) => $field->isSortable($request))
            ->map(function (Sortable $field) use ($request) {
                $filter = SortableFilter::make();

                if ($field instanceof BelongsTo || $field instanceof HasOne) {
                    return $filter->usingRelation($field)->setColumn($field->qualifySortable($request));
                }

                return null;
            })->filter();
    }

    /**
     * @return self<array-key, mixed>
     */
    public function forShow(RestifyRequest $request, Repository $repository): self
    {
        return $this->filter(function ($related) use ($request, $repository) {
            if ($related instanceof Field) {
                return $related->isShownOnShow($request, $repository);
            }

            return $related;
        });
    }

    /**
     * @return self<array-key, mixed>
     */
    public function forIndex(RestifyRequest $request, Repository $repository): self
    {
        return $this->filter(function ($related) use ($request, $repository) {
            if ($related instanceof Field) {
                return $related->isShownOnIndex($request, $repository);
            }

            return $related;
        });
    }

    /**
     * @return self<array-key, mixed>
     */
    public function forMcp(RestifyRequest $request, Repository $repository): self
    {
        return $this->filter(function (Related $related) {
            // If there's an EagerField, check its repository class
            if ($related->field && $related->field->repositoryClass) {
                return in_array(HasMcpTools::class, class_uses_recursive($related->field->repositoryClass), true);
            }

            // For string relationships (without EagerField), we need to find the repository
            // This happens when relationships are defined as static::$related = ['user']
            // We'll allow these through and let the serialization handle the filtering
            return true;
        });
    }

    /**
     * @return self<array-key, mixed>
     */
    public function inRequest(RestifyRequest $request, Repository $repository): self
    {
        return $this->filter(function (mixed $repositoryRelatedField, $repositoryRelatedKey) use (
            $request,
            $repository
        ) {
            if ($repositoryRelatedField instanceof EagerField) {
                if ($repository->getEagerParent()) {
                    $relatedKey = $repository->getEagerParent().'.'.$repositoryRelatedKey;
                } elseif ($request->related()->rootKey === $repository::uriKey()) {
                    $relatedKey = $repository::uriKey().'.'.$repositoryRelatedKey;
                } else {
                    $relatedKey = $repositoryRelatedKey;
                }

                $relatedQuery = $request->related()->getRelatedQueryFor($relatedKey);

                if ($relatedQuery) {
                    $repositoryRelatedField->withRelatedQuery($relatedQuery);
                }

                return (bool) $relatedQuery;
            }

            // might be a closure or a normal relationship
            return $request->related()->hasRelation($repository::uriKey().'.'.$repositoryRelatedKey);
        });
    }

    /**
     * @return self<TKey, Related>
     */
    public function mapIntoRelated(RestifyRequest $request, Repository $repository): self
    {
        return $this->map(function ($value, $key) use ($request, $repository) {
            $related = new Related($key, $value instanceof EagerField ? $value : null);

            if (is_callable($value)) {
                $related->resolveUsing($value);
            }

            return $related->columns($request->related()->getColumnsFor($repository::uriKey().'.'.$related->getRelation()));
        });
    }

    /**
     * @return self<array-key, mixed>
     */
    public function authorized(RestifyRequest $request)
    {
        return $this
            ->intoAssoc()
            ->filter(fn ($key, $value) => $key instanceof EagerField ? $key->authorize($request) : true);
    }

    /**
     * @return self<array-key, mixed>
     */
    public function onlySearchable(RestifyRequest $request): self
    {
        return $this->forBelongsToRelations($request)
            ->filter(fn (BelongsTo $field) => $field->isSearchable());
    }

    /**
     * @return self<array-key, mixed>
     */
    public function forRequest(RestifyRequest $request, Repository $repository): self
    {
        if (! $request->related()->hasRelated()) {
            return self::make([]);
        }

        return $this
            ->intoAssoc()
            ->inRequest($request, $repository)
            ->authorized($request)
            ->when($request->isShowRequest(), fn (self $collection) => $collection->forShow($request, $repository))
            ->when($request->isIndexRequest(), fn (self $collection) => $collection->forIndex($request, $repository))
            ->when($repository->detectMcpRequest(), fn (self $collection) => $collection->forIndex($request, $repository));
    }

    /**
     * @return self<array-key, mixed>
     */
    public function unserialized(RestifyRequest $request, Repository $repository)
    {
        return $this->filter(function (Related $related) use ($request, $repository) {
            return ! in_array(
                $related->uniqueIdentifierForRepository($repository),
                $request->related()->resolvedRelationships,
                true
            );
        });
    }

    /**
     * @return self<array-key, mixed>
     */
    public function markQuerySerialized(RestifyRequest $request, Repository $repository): self
    {
        return $this->each(function (Related $related) {
            //            dd($related->getValue());
            $related->relatedQuery?->serialized();

            return $related;
        });
    }
}
