<?php

namespace Binaryk\LaravelRestify\Filters\Sorts;

class NaturalSortFilter
{
    /**
     * @param  mixed  $request
     * @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Eloquent\Relations\Relation<*, *, *>  $query
     * @param  mixed  $value
     */
    public function __invoke($request, $query, $value, string $column): void
    {
        $query->orderByRaw("CAST({$column} AS UNSIGNED) {$value}, {$column} {$value}");
    }
}
