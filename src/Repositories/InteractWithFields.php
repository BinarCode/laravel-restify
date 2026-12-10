<?php

namespace Binaryk\LaravelRestify\Repositories;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;

trait InteractWithFields
{
    /**
     * Resolvable attributes.
     *
     * @return array<array-key, mixed>
     */
    public function fields(RestifyRequest $request): array
    {
        return [];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function fieldsForIndex(RestifyRequest $request): array
    {
        return $this->fields($request);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function fieldsForShow(RestifyRequest $request): array
    {
        return $this->fields($request);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function fieldsForUpdate(RestifyRequest $request): array
    {
        return $this->fields($request);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function fieldsForStore(RestifyRequest $request): array
    {
        return $this->fields($request);
    }
}
