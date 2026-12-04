<?php

namespace Binaryk\LaravelRestify\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RepositoryNotFoundException extends NotFoundHttpException
{
    public static function make(string $class): self
    {
        return new static(__('Repository :name not found.', [
            'name' => $class,
        ]));
    }
}
