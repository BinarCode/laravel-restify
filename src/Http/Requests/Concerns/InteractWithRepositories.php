<?php

namespace Binaryk\LaravelRestify\Http\Requests\Concerns;

use Binaryk\LaravelRestify\Exceptions\RepositoryException;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Repositories\Repository;
use Binaryk\LaravelRestify\Repositories\RepositoryInstance;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Services\Search\RepositorySearchService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Pipeline\Pipeline;
use Throwable;

/**
 * @mixin RestifyRequest
 */
trait InteractWithRepositories
{
    /**
     * @param  string|null  $key
     *
     * @throws Throwable
     */
    public function repository($key = null): Repository
    {
        try {
            $key = $key ?? $this->route('repository') ?? $this->input('mcp_repository_key');

            /**
             * @var Repository|null $class
             */
            if (is_null($key) && $class = Restify::repositoryClassForPrefix($this->getRequestUri())) {
                $key = $class::uriKey();
            }

            throw_if(is_null($key), RepositoryException::missingKey());

            $repository = Restify::repository($key);

            throw_unless(
                $repository::authorizedToUseRepository($this),
                RepositoryException::unauthorized($repository::uriKey())
            );

            throw_unless(
                $repository::authorizedToUseRoute($this),
                RepositoryException::routeUnauthorized($this->getRequestUri())
            );

            app(Pipeline::class)
                ->send($this)
                ->through(optional($repository::collectMiddlewares($this))->all())
                ->thenReturn();

            app()->singleton(RepositoryInstance::class, fn ($app) => new RepositoryInstance($repository));

            return $repository;
        } catch (RepositoryException $e) {
            abort($e->getCode() ?: JsonResponse::HTTP_BAD_REQUEST, $e->getMessage());
        }
    }

    public function repositoryWith(Model $model, ?string $uriKey = null): Repository
    {
        $repository = $this->repository($uriKey);

        return $repository::resolveWith($model);
    }

    /**
     * Compatible with Laravel's FormRequest::model() signature (13.44+). The extra arguments are ignored.
     *
     * @param  string|null  $uriKey
     * @param  mixed  $modelClass
     *
     * @phpstan-return Model
     */
    public function model($uriKey = null, $modelClass = null, ?Closure $callback = null): Model
    {
        $repository = $this->repository($uriKey);

        return $repository::newModel();
    }

    /**
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function newQuery(?string $uriKey = null): Builder|Relation
    {
        if (! $this->isViaRepository()) {
            return $this->model($uriKey)->newQuery();
        }

        return $this->viaQuery();
    }

    public function viaQuery(): Relation
    {
        return $this->relatedEagerField()->getRelation();
    }

    /**
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function modelQuery(?string $repositoryId = null, ?string $uriKey = null): Builder|Relation
    {
        return $this->newQuery($uriKey)->where(
            $this->model($uriKey)->getRouteKeyName(),
            $repositoryId ?? $this->route('repositoryId')
        );
    }

    /**
     * The model query scoped by the repository mainQuery, as show and index requests are.
     *
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function scopedModelQuery(?string $repositoryId = null, ?string $uriKey = null): Builder|Relation
    {
        $query = $this->modelQuery($repositoryId, $uriKey);

        if (! config('restify.repositories.apply_main_query_to_actions_and_getters', true)) {
            return $query;
        }

        return $this->repository($uriKey)::mainQuery($this, $query);
    }

    /**
     * @param  list<int|string>  $repositoryIds
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function modelsQuery(array $repositoryIds, ?string $uriKey = null): Builder|Relation
    {
        return $this->newQuery($uriKey)->whereIn(
            $this->model($uriKey)->getRouteKeyName(),
            $repositoryIds
        );
    }

    /**
     * The model query for an update, patch or delete, scoped by the repository mainQuery.
     *
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function writableModelQuery(?string $repositoryId = null, ?string $uriKey = null): Builder|Relation
    {
        return $this->scopeForWrite($this->modelQuery($repositoryId, $uriKey), $uriKey);
    }

    /**
     * @param  list<int|string>  $repositoryIds
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function writableModelsQuery(array $repositoryIds, ?string $uriKey = null): Builder|Relation
    {
        return $this->scopeForWrite($this->modelsQuery($repositoryIds, $uriKey), $uriKey);
    }

    /**
     * @param  Builder<Model>|Relation<Model, Model, mixed>  $query
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    private function scopeForWrite(Builder|Relation $query, ?string $uriKey): Builder|Relation
    {
        if (! config('restify.repositories.apply_main_query_to_writes', true)) {
            return $query;
        }

        return $this->repository($uriKey)::mainQuery($this, $query);
    }

    /**
     * The parent model of an attach, detach or sync, scoped by the repository mainQuery like other writes.
     */
    public function findWritableModelOrFail(?string $uriKey = null): Model
    {
        return once(fn () => $this->writableModelQuery(uriKey: $uriKey)->firstOrFail());
    }

    /**
     * @param  int|string|null  $id
     */
    public function findModelOrFail($id = null, ?string $uriKey = null): Model
    {
        return $id
            ? $this->modelQuery($id, $uriKey)->firstOrFail()
            : once(function () use ($uriKey) {
                return $this->modelQuery(uriKey: $uriKey)->firstOrFail();
            });
    }

    public function isViaRepository(): bool
    {
        $parentRepository = $this->route('parentRepository');
        $parentRepositoryId = $this->route('parentRepositoryId');

        // TODO: Find another implementation for prefixes:
        $matchSomePrefixes = collect(Restify::$repositories)->some(fn (
            $repository
        ) => $repository::prefix() === "$parentRepository/$parentRepositoryId");

        if ($matchSomePrefixes) {
            return false;
        }

        return $parentRepository && $parentRepositoryId;
    }

    /**
     * @return Builder<Model>
     */
    public function filteredQuery(): Builder
    {
        $query = RepositorySearchService::make()->search($this, $this->repository());

        if (! $query instanceof Relation) {
            return $query;
        }

        $builder = $query->getQuery();

        if ($builder->getQuery()->columns === null) {
            $builder->select($builder->getModel()->qualifyColumn('*'));
        }

        return $builder;
    }
}
