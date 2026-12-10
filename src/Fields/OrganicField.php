<?php

namespace Binaryk\LaravelRestify\Fields;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpIndexRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpRequestable;
use Binaryk\LaravelRestify\MCP\Requests\McpShowRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpStoreRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpUpdateRequest;
use Binaryk\LaravelRestify\Traits\ProxiesCanSeeToGate;
use Closure;
use Illuminate\Http\Request;

abstract class OrganicField extends BaseField
{
    use ProxiesCanSeeToGate;

    /**
     * @var callable|null
     */
    public $canSeeCallback;

    /**
     * @var callable|null
     */
    public $canUpdateCallback;

    /**
     * @var callable|null
     */
    public $canPatchCallback;

    /**
     * @var callable|null
     */
    public $canUpdateBulkCallback;

    /**
     * @var callable|null
     */
    public $canStoreCallback;

    /**
     * @var mixed
     */
    public $readonlyCallback;

    /**
     * @var mixed
     */
    public $hiddenCallback;

    /**
     * @var array<int|string, mixed>
     */
    public array $rules = [];

    /**
     * @var array<int|string, mixed>
     */
    public array $storingRules = [];

    /**
     * @var array<int|string, mixed>
     */
    public array $storingBulkRules = [];

    /**
     * @var array<int|string, mixed>
     */
    public array $updateBulkRules = [];

    /**
     * @var array<int|string, mixed>
     */
    public array $updatingRules = [];

    /**
     * @var array<string, mixed>
     */
    public array $messages = [];

    /**
     * @var mixed
     */
    public $showOnIndex = true;

    /**
     * @var mixed
     */
    public $showOnShow = true;

    /**
     * @var mixed
     */
    public $showOnMcp = true;

    /**
     * @var bool|callable|null
     */
    public $hideFromMcpCallback;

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
     * @param  bool|callable  $callback
     * @return $this
     */
    public function showOnMcp($callback = true)
    {
        $this->showOnMcp = $callback instanceof Closure
            ? $callback
            : fn () => (bool) $callback;

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function hideFromMcp($callback = true)
    {
        $this->hideFromMcpCallback = $callback instanceof Closure
            ? $callback
            : fn () => (bool) $callback;

        return $this;
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnShow(RestifyRequest $request, $repository): bool
    {
        if ($this->isHidden($request)) {
            return false;
        }

        // Check MCP-specific visibility for MCP requests
        if ($request instanceof McpRequestable) {
            return $this->isShownOnMcp($request, $repository);
        }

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
        if ($this->isHidden($request)) {
            return false;
        }

        // Check MCP-specific visibility for MCP requests
        if ($request instanceof McpRequestable) {
            return $this->isShownOnMcp($request, $repository);
        }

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
     * @param  mixed  $repository
     */
    public function isShownOnMcp(RestifyRequest $request, $repository): bool
    {
        // Check if field is hidden from MCP
        if ($this->isHiddenFromMcp($request, $repository)) {
            return false;
        }

        // For store and update requests, hidden fields should still be writable
        // So we check isHidden() only for show/index requests
        $isReadOperation = $request instanceof McpShowRequest || $request instanceof McpIndexRequest;

        if ($isReadOperation && $this->isHidden($request)) {
            return false;
        }

        if (is_callable($this->showOnMcp)) {
            return call_user_func($this->showOnMcp, $request, $repository);
        }

        // For MCP show requests, check the base showOnShow property without recursion
        if ($request instanceof McpShowRequest) {
            if (is_callable($this->showOnShow)) {
                $this->showOnShow = call_user_func($this->showOnShow, $request, $repository);
            }

            return $this->showOnShow;
        }

        // For MCP index requests, check the base showOnIndex property without recursion
        if ($request instanceof McpIndexRequest) {
            if (is_callable($this->showOnIndex)) {
                $this->showOnIndex = call_user_func($this->showOnIndex, $request, $repository);
            }

            return $this->showOnIndex;
        }

        // For MCP store requests, check if field is not readonly
        if ($request instanceof McpStoreRequest) {
            return ! $this->isReadonly($request);
        }

        // For MCP update requests, check if field is not readonly
        if ($request instanceof McpUpdateRequest) {
            return ! $this->isReadonly($request);
        }

        return $this->showOnMcp;
    }

    /**
     * @param  mixed  $repository
     */
    public function isHiddenFromMcp(RestifyRequest $request, $repository): bool
    {
        return with($this->hideFromMcpCallback, function ($callback) use ($request, $repository) {
            if ($callback === true || (is_callable($callback) && call_user_func($callback, $request, $repository))) {
                return true;
            }

            return false;
        });
    }

    /**
     * @return mixed
     */
    public function authorize(Request $request)
    {
        return $this->authorizedToSee($request);
    }

    /**
     * @return mixed
     */
    public function authorizedToSee(Request $request)
    {
        return $this->canSeeCallback ? call_user_func($this->canSeeCallback, $request) : true;
    }

    /**
     * @return mixed
     */
    public function authorizedToUpdate(Request $request)
    {
        return $this->canUpdateCallback ? call_user_func($this->canUpdateCallback, $request) : true;
    }

    /**
     * @return mixed
     */
    public function authorizedToPatch(Request $request)
    {
        return $this->canPatchCallback ? call_user_func($this->canPatchCallback, $request) : true;
    }

    /**
     * @return mixed
     */
    public function authorizedToUpdateBulk(Request $request)
    {
        return $this->canUpdateBulkCallback ? call_user_func($this->canUpdateBulkCallback, $request) : true;
    }

    /**
     * @return mixed
     */
    public function authorizedToStore(Request $request)
    {
        return $this->canStoreCallback ? call_user_func($this->canStoreCallback, $request) : true;
    }

    /**
     * @return $this
     */
    public function canSee(Closure $callback)
    {
        $this->canSeeCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function canUpdate(Closure $callback)
    {
        $this->canUpdateCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function canPatch(Closure $callback)
    {
        $this->canPatchCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function canUpdateBulk(Closure $callback)
    {
        $this->canUpdateBulkCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function canStore(Closure $callback)
    {
        $this->canStoreCallback = $callback;

        return $this;
    }

    /**
     * @param  bool|callable  $callback
     * @return $this
     */
    public function readonly($callback = true)
    {
        $this->readonlyCallback = $callback;

        return $this;
    }

    /**
     * @return bool
     */
    public function isReadonly(RestifyRequest $request)
    {
        return with($this->readonlyCallback, function ($callback) use ($request) {
            if ($callback === true || (is_callable($callback) && call_user_func($callback, $request))) {
                return true;
            }

            return false;
        });
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnUpdate(RestifyRequest $request, $repository): bool
    {
        // Check MCP-specific visibility for MCP requests
        if ($request instanceof McpRequestable) {
            return $this->isShownOnMcp($request, $repository);
        }

        return ! $this->isReadonly($request);
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnUpdateBulk(RestifyRequest $request, $repository): bool
    {
        // Check MCP-specific visibility for MCP requests
        if ($request instanceof McpRequestable) {
            return $this->isShownOnMcp($request, $repository);
        }

        return ! $this->isReadonly($request);
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnStore(RestifyRequest $request, $repository): bool
    {
        // Check MCP-specific visibility for MCP requests
        if ($request instanceof McpRequestable) {
            return $this->isShownOnMcp($request, $repository);
        }

        return ! $this->isReadonly($request);
    }

    /**
     * @param  mixed  $repository
     */
    public function isShownOnStoreBulk(RestifyRequest $request, $repository): bool
    {
        // Check MCP-specific visibility for MCP requests
        if ($request instanceof McpRequestable) {
            return $this->isShownOnMcp($request, $repository);
        }

        return ! $this->isReadonly($request);
    }

    /**
     * @return bool
     */
    public function isHidden(RestifyRequest $request)
    {
        return with($this->hiddenCallback, function ($callback) use ($request) {
            if ($callback === true || (is_callable($callback) && call_user_func($callback, $request))) {
                return true;
            }

            return false;
        });
    }
}
