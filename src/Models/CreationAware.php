<?php

namespace Binaryk\LaravelRestify\Models;

interface CreationAware
{
    /**
     * @param  array<array-key, mixed>  $attributes
     */
    public static function createWithAttributes(array $attributes): ?self;
}
