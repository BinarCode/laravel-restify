<?php

namespace Binaryk\LaravelRestify\Http\Requests;

use Binaryk\LaravelRestify\Actions\Action;
use Binaryk\LaravelRestify\MCP\Requests\McpActionRequest;
use Binaryk\LaravelRestify\Services\Search\RepositorySearchService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class ActionRequest extends RestifyRequest
{
    /**
     * @return Collection<int, mixed>
     */
    protected function availableActions()
    {
        return $this->repository()->availableActions($this);
    }

    /**
     * @return mixed
     */
    public function action()
    {
        return once(function () {
            return $this->availableActions()->first(function ($action) {
                return $this->query('action') === Action::guessUriKey($action);
            }) ?: ($this->actionExists()
                ? abort(JsonResponse::HTTP_FORBIDDEN, 'You don\'t have permission to run this action.')
                : abort(JsonResponse::HTTP_NOT_FOUND, 'Action not found.'));
        });
    }

    protected function actionExists(): bool
    {
        $repository = $this->repository();

        $actions = $this->isForRepositoryRequest()
            ? $repository->resolveShowActions($this)
            : $repository->resolveIndexActions($this);

        return $actions
            ->merge($repository->resolveInvokableActions($this))
            ->contains(function (mixed $action) {
                return Action::guessUriKey($action) === $this->query('action');
            });
    }

    /**
     * @return Builder<Model>|Relation<Model, Model, mixed>
     */
    public function builder(Action $action, int $size): Builder|Relation
    {
        return tap(RepositorySearchService::make()->search($this, $this->repository()),
            function ($query) use ($action) {
                $action::indexQuery($this, $query);
            })
            ->when($this->input('repositories') !== 'all', function ($query) {
                $query->whereKey($this->input('repositories', []));
            })
            ->latest($this->model()->getKeyName());
    }

    /**
     * @param  int  $count
     * @return array<int, mixed>
     */
    public function collectRepositories(Action $action, $count, Closure $callback): array
    {
        $output = [];

        if (($query = $this->builder($action, $count))->count() === 0) {
            $output[] = $callback(Collection::make([]));
        }

        $query->chunk($count, function ($chunk) use ($callback, &$output) {
            $output[] = $callback(Collection::make($chunk));
        });

        return $output;
    }

    public function isForRepositoryRequest(): bool
    {
        if ($this instanceof McpActionRequest) {
            return $this->input('id') != null;
        }

        return $this instanceof RepositoryActionRequest;
    }
}
