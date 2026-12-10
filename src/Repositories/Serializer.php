<?php

namespace Binaryk\LaravelRestify\Repositories;

use Binaryk\LaravelRestify\Contracts\RestifySearchable;
use Binaryk\LaravelRestify\Fields\Field;
use Binaryk\LaravelRestify\Filters\SortableFilter;
use Binaryk\LaravelRestify\Http\Requests\RepositoryIndexRequest;
use Binaryk\LaravelRestify\Http\Requests\RepositoryShowRequest;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Restify;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use JsonSerializable;

class Serializer implements JsonSerializable, Responsable
{
    use ConditionallyLoadsAttributes;

    /**
     * @var Collection<array-key, Repository>|null
     */
    protected ?Collection $items = null;

    protected int $perPage = RestifySearchable::DEFAULT_PER_PAGE;

    protected bool $withoutHiddenAttributes = false;

    /**
     * @param  array<array-key, mixed>  $related
     * @param  array<string, mixed>|null  $meta
     */
    public function __construct(
        private Repository $repository,
        private array $related = [],
        private ?SortableFilter $sort = null,
        private ?array $meta = [],
    ) {
        $this->perPage = ($this->repository)::$defaultPerPage;
    }

    public function repository(Repository $class): self
    {
        $this->repository = $class;

        return $this;
    }

    /**
     * @param  mixed  ...$related
     */
    public function related(...$related): self
    {
        $this->related = collect(Arr::wrap($related))->flatten()->all();

        return $this;
    }

    public function sort(SortableFilter $sort): self
    {
        $this->sort = $sort;

        return $this;
    }

    public function sortAsc(string $column): self
    {
        return $this->sort(SortableFilter::make()->setColumn($column)->asc());
    }

    public function sortDesc(string $column): self
    {
        return $this->sort(SortableFilter::make()->setColumn($column)->desc());
    }

    public function perPage(int $perPage): self
    {
        $this->perPage = $perPage;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function indexMeta(array $meta): self
    {
        $this->meta = $meta;

        return $this;
    }

    public function withoutHiddenAttributes(): self
    {
        $this->withoutHiddenAttributes = true;

        return $this;
    }

    public function model(Model $model): self
    {
        $this->repository = $this->repository::resolveWith($model);

        return $this;
    }

    /**
     * @param  Collection<array-key, Model>  $models
     */
    public function models(Collection $models): self
    {
        if ($models->count() === 1) {
            return $this->model($models->first());
        }

        $this->items = $models
            ->filter(fn ($model) => $model instanceof Model)
            ->map(fn (Model $value) => $this->repository::resolveWith($value));

        return $this;
    }

    public function jsonSerialize(): mixed
    {
        if (is_null($this->items) || $this->items->count() === 1) {
            $request = $this->request(RepositoryShowRequest::class);
            $serialized = $this->repository->serializeForShow($request);

            if ($this->withoutHiddenAttributes) {
                $serialized = $this->stripHiddenAttributes($this->repository, $serialized, $request);
            }

            return tap($serialized, fn (array &$data) => $data['meta'] = array_merge($data['meta'] ?? [], $this->meta));
        }

        $paginator = new Paginator($this->items->values(), $this->perPage);

        if (! $this->hasCustomRepository()) {
            return ['data' => $paginator->getCollection()];
        }

        $request = $this->request(RepositoryIndexRequest::class);
        $items = $paginator->getCollection();

        return $this->filter([
            'meta' => $this->meta ?: RepositoryCollection::meta($paginator->toArray()),
            'links' => array_merge(RepositoryCollection::paginationLinks($paginator->toArray()), [
                'filters' => Restify::path($this->repository::uriKey().'/filters'),
            ]),
            'data' => $items
                ->when(
                    $this->sort?->direction() === 'desc' ? $this->sort->column() : null,
                    fn (Collection $items, string $column) => $items->sortByDesc($column)
                )
                ->when(
                    $this->sort?->direction() === 'asc' ? $this->sort->column() : null,
                    fn (Collection $items, string $column) => $items->sortBy($column)
                )
                ->map(fn (Repository $repository): array => $this->withoutHiddenAttributes
                    ? $this->stripHiddenAttributes($repository, $repository->serializeForIndex($request), $request)
                    : $repository->serializeForIndex($request)),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $serialized
     * @return array<array-key, mixed>
     */
    private function stripHiddenAttributes(Repository $repository, array $serialized, RestifyRequest $request): array
    {
        $model = $repository->resource;
        $hiddenAttributes = $model->getHidden();

        if (($hiddenAttributes === [] && $model->getVisible() === []) || ! is_array($serialized['attributes'] ?? null)) {
            return $serialized;
        }

        $hiddenKeys = $hiddenAttributes;

        foreach ($repository->collectFields($request) as $field) {
            if (! $field instanceof Field || ! HiddenModelAttributes::hidesField($model, $field)) {
                continue;
            }

            $serializedKey = $field->getAttribute();

            if (is_string($serializedKey)) {
                $hiddenKeys[] = $serializedKey;
            }
        }

        $serialized['attributes'] = array_diff_key($serialized['attributes'], array_flip($hiddenKeys));

        return $serialized;
    }

    private function request(?string $class = null): RestifyRequest
    {
        /**
         * @var RestifyRequest $request
         */
        $request = app($class ?? RestifyRequest::class);

        $request->merge([
            'related' => implode(',', $this->related),
        ]);

        return $request;
    }

    public function toResponse($request)
    {
        return $this;
    }

    private function hasCustomRepository(): bool
    {
        return get_class($this->repository) !== Repository::class;
    }
}
