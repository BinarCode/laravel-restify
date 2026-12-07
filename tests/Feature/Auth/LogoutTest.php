<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Feature\Auth;

use Binaryk\LaravelRestify\Tests\Fixtures\User\SanctumUser;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\SanctumServiceProvider;
use Laravel\Sanctum\TransientToken;
use PHPUnit\Framework\Attributes\Test;

class LogoutTest extends IntegrationTestCase
{
    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), [
            SanctumServiceProvider::class,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Route::restifyAuth('auth', ['logout']);

        $this->app['auth']->forgetGuards();
    }

    #[Test]
    public function a_bearer_token_logout_revokes_only_that_token(): void
    {
        $user = SanctumUser::query()->create(['name' => 'Known', 'email' => 'known@example.com', 'password' => Hash::make('password')]);

        $laptop = $user->createToken('laptop');
        $user->createToken('phone');

        $this->withToken($laptop->plainTextToken)
            ->postJson('auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Successfully logged out.');

        $this->assertDatabaseMissing(PersonalAccessToken::class, ['id' => $laptop->accessToken->getKey()]);
        $this->assertDatabaseCount(PersonalAccessToken::class, 1);
    }

    #[Test]
    public function a_cookie_authenticated_request_logs_out_without_a_token_to_revoke(): void
    {
        $user = SanctumUser::query()->create(['name' => 'Known', 'email' => 'known@example.com', 'password' => Hash::make('password')]);
        $user->createToken('phone');

        $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum')
            ->postJson('auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Successfully logged out.');

        $this->assertDatabaseCount(PersonalAccessToken::class, 1);
    }

    #[Test]
    public function a_request_without_a_token_is_unauthenticated(): void
    {
        $this->postJson('auth/logout')->assertUnauthorized();
    }
}
