<?php

namespace Binaryk\LaravelRestify\Traits;

trait Metable
{
    /**
     * @var array<string, mixed>
     */
    public array $meta = [];

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return $this->meta;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function withMeta(array $meta): self
    {
        $this->meta = array_merge($this->meta, $meta);

        return $this;
    }
}
