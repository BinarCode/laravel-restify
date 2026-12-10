<?php

namespace Binaryk\LaravelRestify\Tests\Actions;

use Binaryk\LaravelRestify\Tests\Fixtures\Post\InvalidatePostAction;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\PostRepository;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Testing\Fluent\AssertableJson;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

class ListActionsControllerTest extends IntegrationTestCase
{
    public function test_could_list_actions_for_given_repository(): void
    {
        $this->mockPosts(1, 2);

        $_SERVER['actions.posts.publish.onlyOnShow'] = true;

        $this->getJson(PostRepository::route('1/actions'))
            ->assertSuccessful()
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->count('data', 3)
                    ->where('data.0.uriKey', 'publish-post-action')
                    ->where('data.1.uriKey', 'invalidate-post-action')
                    ->etc()
            );
    }

    public function test_can_list_actions_only_for_show(): void
    {
        $this->mockPosts(1, 2);

        $_SERVER['actions.posts.onlyOnShow'] = true;

        $this->getJson(PostRepository::route('1/actions'))
            ->assertSuccessful()
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->count('data', 2)
                    ->where('data.0.uriKey', 'invalidate-post-action')
                    ->etc()
            );

        $this->getJson(PostRepository::route('actions'))
            ->assertSuccessful()
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->count('data', 2)
                    ->where('data.0.uriKey', 'publish-post-action')
                    ->etc()
            );

        $_SERVER['actions.posts.onlyOnShow'] = false;

        $this->getJson(PostRepository::route('1/actions'))
            ->assertSuccessful()
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->count('data', 1)
                    ->etc()
            );

        $this->getJson(PostRepository::route('actions'))
            ->assertSuccessful()
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->count('data', 3)
                    ->where('data.0.uriKey', 'publish-post-action')
                    ->where('data.1.uriKey', 'invalidate-post-action')
                    ->etc()
            );
    }

    #[Test]
    #[TestWith(['showOnShow', true, 1])]
    #[TestWith(['showOnShow', false, 0])]
    #[TestWith(['hideFromShow', true, 0])]
    #[TestWith(['hideFromShow', false, 1])]
    public function visibility_accepts_a_closure_on_the_show_listing(string $method, bool $closureResult, int $expected): void
    {
        $this->mockPosts(1, 1);

        PostRepository::partialMock()->shouldReceive('actions')->andReturn([
            InvalidatePostAction::new()->{$method}(fn () => $closureResult),
        ]);

        $this->getJson(PostRepository::route('1/actions'))
            ->assertSuccessful()
            ->assertJsonCount($expected, 'data');
    }

    #[Test]
    #[TestWith(['showOnIndex', true, 1])]
    #[TestWith(['showOnIndex', false, 0])]
    #[TestWith(['hideFromIndex', true, 0])]
    #[TestWith(['hideFromIndex', false, 1])]
    public function visibility_accepts_a_closure_on_the_index_listing(string $method, bool $closureResult, int $expected): void
    {
        PostRepository::partialMock()->shouldReceive('actions')->andReturn([
            InvalidatePostAction::new()->{$method}(fn () => $closureResult),
        ]);

        $this->getJson(PostRepository::route('actions'))
            ->assertSuccessful()
            ->assertJsonCount($expected, 'data');
    }
}
