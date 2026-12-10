<?php

namespace Binaryk\LaravelRestify\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureJsonApiHeaderMiddleware
{
    /** @var array<int, string> */
    protected $acceptHeaders = [
        'application/vnd.api+json',
        'application/json',
    ];

    /**
     * @param  Request  $request
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = null)
    {
        if (! collect($this->acceptHeaders)->contains($request->header('Accept'))) {
            abort(400, 'Missing or invalid Accept header.');
        }

        return $next($request);
    }
}
