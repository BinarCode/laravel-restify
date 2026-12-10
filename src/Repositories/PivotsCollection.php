<?php

namespace Binaryk\LaravelRestify\Repositories;

use Binaryk\LaravelRestify\Fields\Field;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

/**
 * @template TKey of array-key
 * @template TValue of Field
 *
 * @extends Collection<TKey, TValue>
 */
class PivotsCollection extends Collection
{
    /**
     * @return self<TKey, TValue>
     */
    public function resolveFromPivot(Pivot $pivot): self
    {
        return $this->map(function (Field $field) use ($pivot) {
            return $field->resolveCallback(fn () => $pivot->{$field->attribute});
        });
    }
}
