<?php

namespace Binaryk\LaravelRestify\Tests\Controllers;

use Binaryk\LaravelRestify\Tests\Fixtures\Post\Post;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\PostPolicy;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\PostRepository;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Support\Facades\Gate;

class RepositoryStoreBulkControllerTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->authenticate();
    }

    public function test_basic_validation_works(): void
    {
        $this->postJson(PostRepository::route('bulk'), [
            [
                'title' => null,
            ],
        ])
            ->assertStatus(422);
    }

    public function test_bulk_validation_uses_the_field_custom_messages(): void
    {
        $response = $this->postJson(PostRepository::route('bulk'), [
            ['title' => 'First post.'],
            ['title' => null],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('1.title');

        $this->assertSame('This field is required', $response->json('errors')['1.title'][0]);
    }

    public function test_unauthorized_store_bulk(): void
    {
        $_SERVER['restify.post.storeBulk'] = false;

        Gate::policy(Post::class, PostPolicy::class);

        $this->postJson(PostRepository::route('bulk'), [
            [
                'title' => 'Title',
                'description' => 'Title',
            ],
        ])->assertStatus(403);
    }

    public function test_user_can_bulk_create_posts(): void
    {
        $user = $this->mockUsers()->first();

        $this->postJson(PostRepository::route('bulk'), [
            [
                'user_id' => $user->getKey(),
                'title' => 'First post.',
            ],
            [
                'user_id' => $user->getKey(),
                'title' => 'Second post.',
            ],
        ])->assertSuccessful();

        $this->assertDatabaseCount('posts', 2);
    }
}
