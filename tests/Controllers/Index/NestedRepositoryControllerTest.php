<?php

namespace Binaryk\LaravelRestify\Tests\Controllers\Index;

use Binaryk\LaravelRestify\Fields\HasMany;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Tests\Database\Factories\PostFactory;
use Binaryk\LaravelRestify\Tests\Database\Factories\UserFactory;
use Binaryk\LaravelRestify\Tests\Fixtures\Company\Company;
use Binaryk\LaravelRestify\Tests\Fixtures\Company\CompanyRepository;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\Post;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\PostPolicy;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\PostRepository;
use Binaryk\LaravelRestify\Tests\Fixtures\User\User;
use Binaryk\LaravelRestify\Tests\Fixtures\User\UserRepository;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\Fluent\AssertableJson;
use PHPUnit\Framework\Attributes\Test;

class NestedRepositoryControllerTest extends IntegrationTestCase
{
    #[Test]
    public function it_can_list_nested(): void
    {
        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        PostFactory::many(5, [
            'user_id' => UserFactory::one()->id,
        ]);

        $this->getJson(UserRepository::route('1/posts'))->assertJsonCount(5, 'data');

        UserRepository::$related = [];

        $this->getJson(UserRepository::route('1/posts'))->assertForbidden();
    }

    #[Test]
    public function it_can_sort_nested(): void
    {
        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $user = UserFactory::one();

        PostFactory::one(['title' => 'Beta', 'user_id' => $user->id]);
        PostFactory::one(['title' => 'Alpha', 'user_id' => $user->id]);
        PostFactory::one(['title' => 'Gamma', 'user_id' => $user->id]);
        PostFactory::one(['title' => 'Other']);

        $this->assertSame(
            ['Alpha', 'Beta', 'Gamma'],
            $this->getJson(UserRepository::route("$user->id/posts", query: ['sort' => 'title']))
                ->assertOk()
                ->json('data.*.attributes.title'),
        );

        $this->assertSame(
            ['Gamma', 'Beta', 'Alpha'],
            $this->getJson(UserRepository::route("$user->id/posts", query: ['sort' => '-title']))
                ->assertOk()
                ->json('data.*.attributes.title'),
        );
    }

    #[Test]
    public function it_can_show_nested_using_identifier(): void
    {
        $post = PostFactory::one([
            'title' => 'Post.',
        ]);

        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $this->getJson(UserRepository::route("$post->user_id/posts/$post->id"))
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->where('data.attributes.title', 'Post.')
                    ->etc()
            );

        UserRepository::$related = [];

        $this->getJson(UserRepository::route("$post->user_id/posts/$post->id"))->assertForbidden();
    }

    #[Test]
    public function it_can_store_nested_related(): void
    {
        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $user = UserFactory::one();

        $this->postJson(UserRepository::route("$user->id/posts"), [
            'title' => $title = 'Post.',
        ])
            ->assertStatus(201)
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->where('data.attributes.title', $title)
                    ->etc()
            );

        self::assertCount(1, $user->posts()->get());

        UserRepository::$related = [];
        $this->postJson(UserRepository::route("$user->id/posts"), [
            'title' => 'Post.',
        ])->assertForbidden();
    }

    #[Test]
    public function it_can_update_nested_related(): void
    {
        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $post = PostFactory::one([
            'title' => 'Post',
        ]);

        $this->putJson(UserRepository::route("$post->user_id/posts/$post->id"), [
            'title' => $title = 'Updated.',
        ])
            ->assertJson(
                fn (AssertableJson $json) => $json
                    ->where('data.attributes.title', $title)
                    ->etc()
            );

        self::assertSame(
            $title,
            $post->fresh()->title
        );

        UserRepository::$related = [];

        $this->putJson(UserRepository::route("$post->user_id/posts/$post->id"), [
            'title' => 'Updated.',
        ])->assertForbidden();
    }

    #[Test]
    public function it_can_delete_nested_related(): void
    {
        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $post = PostFactory::one([
            'title' => 'Post',
        ]);

        $this->deleteJson(UserRepository::route("$post->user_id/posts/$post->id"))->assertNoContent();

        self::assertNull($post->fresh());

        UserRepository::$related = [];

        $this->deleteJson(UserRepository::route("$post->user_id/posts/$post->id"))->assertForbidden();
    }

    #[Test]
    public function it_will_apply_policies_when_nested_requested(): void
    {
        $_SERVER['restify.post.delete'] = false;

        Gate::policy(Post::class, PostPolicy::class);

        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $post = PostFactory::one([
            'title' => 'Post',
        ]);

        $this->deleteJson(UserRepository::route("$post->user_id/posts/$post->id"))->assertForbidden();
    }

    #[Test]
    public function filtered_query_works_on_a_nested_route(): void
    {
        UserRepository::$related = [
            'posts' => HasMany::make('posts', PostRepository::class),
        ];

        $user = UserFactory::one();

        PostFactory::many(2, ['user_id' => $user->id]);
        PostFactory::one();

        PostRepository::partialMock()
            ->shouldReceive('show')
            ->andReturnUsing(fn (RestifyRequest $request) => response()->json([
                'count' => $request->filteredQuery()->count(),
            ]));

        $this->getJson(UserRepository::route("$user->id/posts/1"))
            ->assertOk()
            ->assertJsonPath('count', 2);
    }

    #[Test]
    public function filtered_query_on_a_nested_many_to_many_route_keeps_the_related_columns(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['created_at' => '2020-01-01 00:00:00']);
        $company->users()->attach($user->id);

        UserRepository::partialMock()
            ->shouldReceive('show')
            ->andReturnUsing(fn (RestifyRequest $request) => response()->json([
                'created_at' => $request->filteredQuery()->first()->created_at->toDateTimeString(),
            ]));

        $this->getJson(CompanyRepository::route("$company->id/users/$user->id"))
            ->assertOk()
            ->assertJsonPath('created_at', '2020-01-01 00:00:00');
    }
}
