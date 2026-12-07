<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Exceptions;

use Binaryk\LaravelRestify\Exceptions\RepositoryNotFoundException;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Contracts\Debug\ExceptionHandler;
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
    public function an_application_can_render_the_exception_its_own_way(): void
    {
        $this->app->make(ExceptionHandler::class)->renderable(
            fn (RepositoryNotFoundException $e) => response()->json(['message' => 'Not here.'], 404)
        );

        $this->getJson(Restify::path('a-repository-that-does-not-exist'))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not here.']);
    }

    #[Test]
    public function resolving_an_unregistered_repository_key_outside_a_request_throws(): void
    {
        $this->expectException(RepositoryNotFoundException::class);
        $this->expectExceptionMessage('Repository a-repository-that-does-not-exist not found.');

        Restify::repository('a-repository-that-does-not-exist');
    }
}
