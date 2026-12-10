<?php

namespace Binaryk\LaravelRestify\Repositories\Casts;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Repositories\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

abstract class RepositoryCast
{
    /**
     * @param  Builder<Model>  $builder
     * @return Collection<array-key, mixed>
     */
    abstract public static function fromBuilder(RestifyRequest $request, Builder $builder, Repository $repository): Collection;

    /**
     * @param  Relation<Model, Model, mixed>  $relation
     * @return Collection<array-key, mixed>
     */
    abstract public static function fromRelation(RestifyRequest $request, Relation $relation, Repository $repository): Collection;
}
