<?php

namespace Binaryk\LaravelRestify\Http\Requests;

use Binaryk\LaravelRestify\Getters\Getter;
use Binaryk\LaravelRestify\MCP\Requests\McpGetterRequest;
use Binaryk\LaravelRestify\Services\Search\RepositorySearchService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class GetterRequest extends RestifyRequest
{
    /**
     * @return Collection<int, mixed>
     */
    protected function availableGetters(): Collection
    {
        return collect($this->repository()->availableGetters($this));
    }

    /**
     * @return mixed
     */
    public function getter()
    {
        return once(function () {
            return $this->availableGetters()->first(function ($getter) {
                return $this->getterKey() === Getter::guessUriKey($getter);
            }) ?: ($this->getterExists()
                ? abort(JsonResponse::HTTP_FORBIDDEN, 'You don\'t have permission to run this getter.')
                : abort(JsonResponse::HTTP_NOT_FOUND, 'Getter not found.'));
        });
    }

    protected function getterExists(): bool
    {
        $repository = $this->repository();

        $getters = $this->isForRepositoryRequest()
            ? $repository->resolveShowGetters($this)
            : $repository->resolveIndexGetters($this);

        return $getters
            ->merge($repository->resolveInvokableGetters($this))
            ->contains(function (mixed $getter) {
                return Getter::guessUriKey($getter) === $this->getterKey();
            });
    }

    protected function getterKey(): ?string
    {
        return $this->route('getter') ?? $this->query('getter');
    }

    /**
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function builder(Getter $getter, int $size): Builder|Relation
    {
        return tap(
            RepositorySearchService::make()->search($this, $this->repository()),
            function ($query) use ($getter) {
                $getter::indexQuery($this, $query);
            }
        )
            ->when($this->input('repositories') !== 'all', function ($query) {
                $query->whereKey($this->input('repositories', []));
            })
            ->latest($this->model()->getKeyName());
    }

    /**
     * @param  int  $count
     * @return array<int, mixed>
     */
    public function collectRepositories(Getter $getter, $count, Closure $callback): array
    {
        $output = [];

        if (($query = $this->builder($getter, $count))->count() === 0) {
            $output[] = $callback(Collection::make([]));
        }

        $query->chunk($count, function ($chunk) use ($callback, &$output) {
            $output[] = $callback(Collection::make($chunk));
        });

        return $output;
    }

    public function isForRepositoryRequest(): bool
    {
        if ($this instanceof McpGetterRequest) {
            return $this->input('id') != null;
        }

        return $this instanceof RepositoryGetterRequest;
    }
}
