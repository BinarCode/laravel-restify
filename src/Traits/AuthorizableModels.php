<?php

namespace Binaryk\LaravelRestify\Traits;

use Binaryk\LaravelRestify\Cache\PolicyCache;
use Binaryk\LaravelRestify\Repositories\Repository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use ReflectionMethod;

/**
 * Could be used as a trait in a model class and in a repository class.
 *
 * @property Model $resource
 *
 * @author Eduard Lupacescu <eduard.lupacescu@binarcode.com>
 */
trait AuthorizableModels
{
    public static function authorizable(): bool
    {
        return ! is_null(Gate::getPolicyFor(static::newModel()));
    }

    public static function authorizedToUseRepository(Request $request): bool
    {
        if (! static::authorizable()) {
            return false;
        }

        $resolver = function () {
            $policy = Gate::getPolicyFor(static::newModel());

            return method_exists($policy, 'allowRestify')
                ? static::checkPolicyMethod($policy, 'allowRestify', get_class(static::newModel()))
                : false;
        };

        return PolicyCache::resolve(fn (): ?string => PolicyCache::keyForAllowRestify(static::uriKey()), $resolver, static::newModel());
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeToShow(Request $request): void
    {
        $this->authorizeTo($request, 'show');
    }

    /**
     * Determine if the user may view this record.
     *
     * On index requests this runs on the paginated rows only, after search, match filters and the pagination
     * meta and links were computed in the database. It is not a confidentiality boundary for the index: restrict
     * rows a user may not list in indexQuery.
     */
    public function authorizedToShow(Request $request): bool
    {
        return $this->authorizedTo($request, 'show');
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorizeToStore(Request $request): void
    {
        if (! static::authorizedToStore($request)) {
            throw new AuthorizationException('Unauthorized to store.');
        }
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorizeToStoreBulk(Request $request): void
    {
        if (! static::authorizedToStoreBulk($request)) {
            throw new AuthorizationException('Unauthorized to store bulk.');
        }
    }

    public static function authorizedToStore(Request $request): bool
    {
        if (static::authorizable()) {
            $policy = Gate::getPolicyFor(static::newModel());

            return method_exists($policy, 'store')
                ? static::checkPolicyMethod($policy, 'store', static::guessModelClassName())
                : false;
        }

        return false;
    }

    public static function authorizedToStoreBulk(Request $request): bool
    {
        if (static::authorizable()) {
            $policy = Gate::getPolicyFor(static::newModel());

            return method_exists($policy, 'storeBulk')
                ? static::checkPolicyMethod($policy, 'storeBulk', static::guessModelClassName())
                : false;
        }

        return false;
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeToUpdate(Request $request): void
    {
        $this->authorizeTo($request, 'update');
    }

    /**
     * @param  string  $method
     * @param  mixed  $model
     */
    public function authorizeToAttach(Request $request, $method, $model): bool
    {
        if (! static::authorizable()) {
            abort(JsonResponse::HTTP_FORBIDDEN, 'Missing policy for the model:'.get_class($this->model()).'.');
        }

        $policyClass = get_class(Gate::getPolicyFor($this->model()));

        $authorized = method_exists($policy = Gate::getPolicyFor($this->model()), $method)
            ? Gate::inspect($method, [$this->model(), $model])
            : abort(403, "Missing method [$method] in your [$policyClass] policy.");

        if ($authorized->denied()) {
            abort(
                $authorized->status() ?? JsonResponse::HTTP_FORBIDDEN,
                $authorized->message() ?? 'You cannot attach model:'.get_class($model).', to the model:'.get_class($this->model()).', check your permissions.'
            );
        }

        return false;
    }

    /**
     * @param  string  $method
     * @param  Collection<array-key, mixed>  $keys
     */
    public function authorizeToSync(Request $request, $method, Collection $keys): bool
    {
        if (! static::authorizable()) {
            abort(JsonResponse::HTTP_FORBIDDEN, 'Missing policy for the model:'.get_class($this->model()).'.');
        }

        $policyClass = get_class(Gate::getPolicyFor($this->model()));

        $authorized = method_exists($policy = Gate::getPolicyFor($this->model()), $method)
            ? Gate::inspect($method, [$this->model(), $keys])
            : abort(403, "Missing method [$method] in your [$policyClass] policy.");

        if ($authorized->denied()) {
            abort(
                $authorized->status() ?? JsonResponse::HTTP_FORBIDDEN,
                $authorized->message() ?? 'You cannot sync key to the model:'.get_class($this->model()).', check your permissions.'
            );
        }

        return false;
    }

    /**
     * @param  string  $method
     * @param  mixed  $model
     * @return void
     */
    public function authorizeToDetach(Request $request, $method, $model)
    {
        if (! static::authorizable()) {
            throw new AuthorizationException;
        }

        if (! method_exists(Gate::getPolicyFor($this->model()), $method)) {
            throw new AuthorizationException;
        }

        Gate::authorize($method, [$this->model(), $model]);
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeToUpdateBulk(Request $request): void
    {
        $this->authorizeTo($request, 'updateBulk');
    }

    /**
     * @return void
     */
    public function authorizeToDeleteBulk(Request $request)
    {
        $this->authorizeTo($request, 'deleteBulk');
    }

    public function authorizedToUpdate(Request $request): bool
    {
        return $this->authorizedTo($request, 'update');
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeToDelete(Request $request): void
    {
        $this->authorizeTo($request, 'delete');
    }

    public function authorizedToDelete(Request $request): bool
    {
        return $this->authorizedTo($request, 'delete');
    }

    /**
     * @param  iterable<string>|string  $ability
     *
     * @throws AuthorizationException
     */
    public function authorizeTo(Request $request, iterable|string $ability): void
    {
        if ($this->authorizedTo($request, $ability) === false) {
            throw new AuthorizationException;
        }
    }

    /**
     * @param  iterable<string>|string  $ability
     */
    public function authorizedTo(Request $request, iterable|string $ability): bool
    {
        if (! static::authorizable()) {
            return false;
        }

        $evaluate = function () use ($ability): bool {
            $policy = Gate::getPolicyFor($this->model());

            if ($policy && is_string($ability) && method_exists($policy, $ability)) {
                return static::checkPolicyMethod($policy, $ability, $this->resource);
            }

            return Gate::check($ability, $this->resource);
        };

        if (! is_string($ability)) {
            return $evaluate();
        }

        $modelKey = $this->resource->getKey();

        if (! is_int($modelKey) && ! is_string($modelKey) && ! is_null($modelKey)) {
            return $evaluate();
        }

        return PolicyCache::resolve(
            fn (): ?string => PolicyCache::keyForPolicyMethods(static::uriKey(), $ability, $modelKey),
            $evaluate,
            $this->model(),
        );
    }

    public static function isRepositoryContext(): bool
    {
        return new static instanceof Repository;
    }

    /**
     * Check a policy method, calling it directly when it has no parameters.
     *
     * Laravel's Gate requires a nullable $user first parameter to allow guest
     * access.  When the policy method has zero parameters Gate denies guests
     * automatically.  This helper detects that case and calls the method
     * directly so policies stay clean.
     */
    protected static function checkPolicyMethod(object $policy, string $method, mixed ...$arguments): bool
    {
        $reflection = new ReflectionMethod($policy, $method);

        if ($reflection->getNumberOfParameters() === 0) {
            return $policy->{$method}();
        }

        return Gate::check($method, $arguments);
    }
}
