<?php

namespace Binaryk\LaravelRestify\Contracts;

interface Airlockable
{
    /**
     * @param  array<int, string>  $abilities
     * @return mixed
     */
    public function createToken(string $name, array $abilities = ['*']);

    /**
     * @return mixed
     */
    public function tokens();
}
