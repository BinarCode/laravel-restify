<?php

namespace Binaryk\LaravelRestify\Contracts;

interface Sanctumable
{
    /**
     * @param  array<int, string>  $abilities
     * @return mixed
     */
    public function createToken(string $name, array $abilities = ['*']);
}
