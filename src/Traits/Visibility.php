<?php

namespace Binaryk\LaravelRestify\Traits;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;

trait Visibility
{
    public bool $showOnIndex = true;

    public bool $showOnShow = true;

    public bool $showOnMcp = true;

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnShow($callback = true)
    {
        $this->showOnShow = $callback;

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnIndex($callback = true)
    {
        $this->showOnIndex = $callback;

        return $this;
    }

    /**
     * @param  bool  $value
     * @return $this
     */
    public function onlyOnShow($value = true)
    {
        $this->showOnIndex = ! $value;
        $this->showOnShow = $value;

        return $this;
    }

    /**
     * @param  bool  $value
     * @return $this
     */
    public function onlyOnIndex($value = true)
    {
        $this->showOnIndex = $value;
        $this->showOnShow = ! $value;

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromShow($callback = true)
    {
        $this->showOnShow = is_callable($callback) ? function () use ($callback) {
            return ! call_user_func_array($callback, func_get_args());
        }
        : ! $callback;

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromIndex($callback = true)
    {
        $this->showOnIndex = is_callable($callback) ? function () use ($callback) {
            return ! call_user_func_array($callback, func_get_args());
        }
        : ! $callback;

        return $this;
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnShow(RestifyRequest $request, $repository): bool
    {
        if (is_callable($this->showOnShow)) {
            $this->showOnShow = call_user_func($this->showOnShow, $request, $repository);
        }

        return $this->showOnShow;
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
        if (is_callable($this->showOnIndex)) {
            $this->showOnIndex = call_user_func($this->showOnIndex, $request, $repository);
        }

        return ! $this->showOnIndex;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnMcp($callback = true)
    {
        $this->showOnMcp = $callback;

        return $this;
    }

    /**
     * @param  bool  $value
     * @return $this
     */
    public function onlyOnMcp($value = true)
    {
        $this->showOnIndex = ! $value;
        $this->showOnShow = ! $value;
        $this->showOnMcp = $value;

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromMcp($callback = true)
    {
        $this->showOnMcp = is_callable($callback) ? function () use ($callback) {
            return ! call_user_func_array($callback, func_get_args());
        }
        : ! $callback;

        return $this;
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnMcp(RestifyRequest $request, $repository): bool
    {
        if (is_callable($this->showOnMcp)) {
            $this->showOnMcp = call_user_func($this->showOnMcp, $request, $repository);
        }

        return $this->showOnMcp;
    }

    /**
     * @param  mixed  $repository
     */
    public function isHiddenFromMcp(RestifyRequest $request, $repository): bool
    {
        return $this->isShownOnMcp($request, $repository) === false;
    }
}
