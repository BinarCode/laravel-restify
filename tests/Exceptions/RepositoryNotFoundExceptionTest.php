<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Exceptions;

use Binaryk\LaravelRestify\Exceptions\RepositoryNotFoundException;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

class RepositoryNotFoundExceptionTest extends IntegrationTestCase
{
    #[Test]
    public function requesting_an_unregistered_repository_key_answers_not_found(): void
    {
        config(['app.debug' => false]);

        $this->getJson(Restify::path('a-repository-that-does-not-exist'))
            ->assertNotFound()
            ->assertJson([
                'message' => 'Repository a-repository-that-does-not-exist not found.',
            ]);
    }

    #[Test]
    public function resolving_an_unregistered_repository_key_outside_a_request_throws(): void
    {
        $this->expectException(RepositoryNotFoundException::class);
        $this->expectExceptionMessage('Repository a-repository-that-does-not-exist not found.');

        Restify::repository('a-repository-that-does-not-exist');
    }
}
