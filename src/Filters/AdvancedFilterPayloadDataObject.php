<?php

namespace Binaryk\LaravelRestify\Filters;

use Spatie\LaravelData\Data;

class AdvancedFilterPayloadDataObject extends Data
{
    /** @var array<array-key, mixed> */
    public array $rest;

    /**
     * @param  array<array-key, mixed>  $rest
     */
    public function __construct(
        public string $key,
        public mixed $value,
        array $rest = []

    ) {
        $this->rest = $rest;
    }
}
