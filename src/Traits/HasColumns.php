<?php

namespace Binaryk\LaravelRestify\Traits;

trait HasColumns
{
    /**
     * Specify the list of columns to be resolved from the database.
     *
     * @var array<array-key, string>|string
     */
    public array|string $columns = '*';

    /**
     * @param  array<array-key, string>|string  $columns
     */
    public function columns(array|string $columns = []): self
    {
        $this->columns = $columns;

        return $this;
    }

    /**
     * @return array<array-key, string>|string
     */
    public function getColumns(): array|string
    {
        return $this->columns === ['*']
            ? '*'
            : $this->columns;
    }

    public function hasCustomColumns(): bool
    {
        return $this->columns !== '*';
    }
}
