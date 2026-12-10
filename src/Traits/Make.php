<?php

namespace Binaryk\LaravelRestify\Traits;

trait Make
{
    /**
     * @param  mixed  ...$arguments
     * @return static
     */
    public static function make(...$arguments)
    {
        return new static(...$arguments);
    }

    /**
     * @param  mixed  ...$arguments
     * @return static
     */
    public static function new(...$arguments)
    {
        return new static(...$arguments);
    }
}
