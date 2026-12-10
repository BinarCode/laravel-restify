<?php

namespace Binaryk\LaravelRestify\Models;

class ActionLogPolicy
{
    /**
     * @param  mixed  $user
     */
    public function allowRestify($user): bool
    {
        return $_SERVER['restify.actionLogs.allowRestify'] ?? true;
    }

    /**
     * @param  mixed  $user
     */
    public function show($user = null): bool
    {
        return $_SERVER['restify.actionLogs.show'] ?? true;
    }

    /**
     * @param  mixed  $user
     */
    public function store($user = null): bool
    {
        return $_SERVER['restify.actionLogs.store'] ?? true;
    }

    /**
     * @param  mixed  $user
     */
    public function storeBulk($user): bool
    {
        return $_SERVER['restify.actionLogs.storeBulk'] ?? true;
    }

    /**
     * @param  mixed  $user
     * @param  mixed  $model
     */
    public function update($user, $model): bool
    {
        return $_SERVER['restify.actionLogs.update'] ?? true;
    }

    /**
     * @param  mixed  $user
     * @param  mixed  $model
     */
    public function delete($user, $model): bool
    {
        return $_SERVER['restify.actionLogs.delete'] ?? true;
    }
}
