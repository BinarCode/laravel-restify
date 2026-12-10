<?php

namespace Binaryk\LaravelRestify\Traits;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Closure;

trait Visibility
{
    public bool $showOnIndex = true;

    public bool $showOnShow = true;

    public bool $showOnMcp = true;

    protected ?Closure $showOnIndexResolver = null;

    protected ?Closure $showOnShowResolver = null;

    protected ?Closure $showOnMcpResolver = null;

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnShow($callback = true)
    {
        $this->setVisibility('showOnShow', $callback);

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnIndex($callback = true)
    {
        $this->setVisibility('showOnIndex', $callback);

        return $this;
    }

    /**
     * @param  bool  $value
     * @return $this
     */
    public function onlyOnShow($value = true)
    {
        $this->setVisibility('showOnIndex', ! $value);
        $this->setVisibility('showOnShow', $value);

        return $this;
    }

    /**
     * @param  bool  $value
     * @return $this
     */
    public function onlyOnIndex($value = true)
    {
        $this->setVisibility('showOnIndex', $value);
        $this->setVisibility('showOnShow', ! $value);

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromShow($callback = true)
    {
        $this->setVisibility('showOnShow', is_callable($callback) ? function () use ($callback) {
            return ! call_user_func_array($callback, func_get_args());
        } : ! $callback);

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromIndex($callback = true)
    {
        $this->setVisibility('showOnIndex', is_callable($callback) ? function () use ($callback) {
            return ! call_user_func_array($callback, func_get_args());
        } : ! $callback);

        return $this;
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnShow(RestifyRequest $request, $repository): bool
    {
        return $this->resolveVisibility('showOnShow', $request, $repository);
    }

    /**
     * @param  mixed  $repository
     */
    public function isHiddenOnShow(RestifyRequest $request, $repository): bool
    {
        return $this->isShownOnShow($request, $repository) === false;
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnIndex(RestifyRequest $request, $repository): bool
    {
        return $this->isHiddenOnIndex($request, $repository) === false;
    }

    /**
     * @param  mixed  $repository
     */
    public function isHiddenOnIndex(RestifyRequest $request, $repository): bool
    {
        return ! $this->resolveVisibility('showOnIndex', $request, $repository);
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnMcp($callback = true)
    {
        $this->setVisibility('showOnMcp', $callback);

        return $this;
    }

    /**
     * @param  bool  $value
     * @return $this
     */
    public function onlyOnMcp($value = true)
    {
        $this->setVisibility('showOnIndex', ! $value);
        $this->setVisibility('showOnShow', ! $value);
        $this->setVisibility('showOnMcp', $value);

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromMcp($callback = true)
    {
        $this->setVisibility('showOnMcp', is_callable($callback) ? function () use ($callback) {
            return ! call_user_func_array($callback, func_get_args());
        } : ! $callback);

        return $this;
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnMcp(RestifyRequest $request, $repository): bool
    {
        return $this->resolveVisibility('showOnMcp', $request, $repository);
    }

    /**
     * @param  mixed  $repository
     */
    public function isHiddenFromMcp(RestifyRequest $request, $repository): bool
    {
        return $this->isShownOnMcp($request, $repository) === false;
    }

    private function setVisibility(string $property, mixed $value): void
    {
        $resolver = $property.'Resolver';

        if (is_callable($value)) {
            $this->{$resolver} = Closure::fromCallable($value);

            return;
        }

        $this->{$resolver} = null;
        $this->{$property} = (bool) $value;
    }

    private function resolveVisibility(string $property, RestifyRequest $request, mixed $repository): bool
    {
        $resolver = $this->{$property.'Resolver'};

        return $resolver instanceof Closure
            ? (bool) $resolver($request, $repository)
            : $this->{$property};
    }
}
