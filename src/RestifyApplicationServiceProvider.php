<?php

namespace Binaryk\LaravelRestify;

use Binaryk\LaravelRestify\Bootstrap\RoutesBoot;
use Binaryk\LaravelRestify\Filters\RelatedDto;
use Binaryk\LaravelRestify\Http\Controllers\Auth\ForgotPasswordController;
use Binaryk\LaravelRestify\Http\Controllers\Auth\LoginController;
use Binaryk\LaravelRestify\Http\Controllers\Auth\LogoutController;
use Binaryk\LaravelRestify\Http\Controllers\Auth\RegisterController;
use Binaryk\LaravelRestify\Http\Controllers\Auth\ResetPasswordController;
use Binaryk\LaravelRestify\Http\Controllers\Auth\VerifyController;
use Binaryk\LaravelRestify\Http\Middleware\RestifyInjector;
use Binaryk\LaravelRestify\MCP\Bootstrap\BootMcpTools;
use Binaryk\LaravelRestify\MCP\McpToolsManager;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use ReflectionException;

class RestifyApplicationServiceProvider extends ServiceProvider
{
    /**
     * @var list<string>
     */
    final public const AUTH_ACTIONS = ['register', 'login', 'logout', 'verifyEmail', 'forgotPassword', 'resetPassword'];

    final public const AUTH_ATTEMPTS_PER_MINUTE = 6;

    final public const LOGIN_ATTEMPTS_PER_IP_PER_MINUTE = 30;

    /**
     * Bootstrap the application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->authorization();
        $this->repositories();
        $this->authRateLimiters();
        $this->authRoutes();
        $this->routes();
        $this->singleton();
    }

    /**
     * Register the application's Rest resources.
     *
     *
     * @throws ReflectionException
     */
    protected function repositories(): void
    {
        Restify::repositoriesFrom(app_path('Restify'), app()->getNamespace());
    }

    /**
     * Configure the Restify authorization services.
     */
    protected function authorization(): void
    {
        $this->gate();

        /*
         * Adding an auth callback. This callback will be verified in the AuthorizeRestify middleware,
         * which is the last middleware in the middleware list from the configuration.
         */
        Restify::auth(fn (): bool => app()->environment('local') || Gate::check('viewRestify'));
    }

    /**
     * Register the Restify gate.
     *
     * This gate determines who can access Restify in non-local environments.
     *
     * This gate is checked in `authorization` method above and it should be overrided in the child
     * service provider
     */
    protected function gate(): void
    {
        Gate::define('viewRestify', function (Authenticatable $user): bool {
            /** @var list<string> $allowedEmails */
            $allowedEmails = [
                //
            ];

            return in_array(data_get($user, 'email'), $allowedEmails, true);
        });
    }

    protected function authRoutes(): void
    {
        Route::macro('restifyAuth', function ($prefix = '/', array $actions = RestifyApplicationServiceProvider::AUTH_ACTIONS) {
            Route::group([
                'prefix' => $prefix,
                'middleware' => ['api'],
            ], function () use ($actions) {
                if (in_array('register', $actions, true)) {
                    Route::post('register', RegisterController::class)
                        ->middleware('throttle:restify.register')
                        ->name('restify.register');
                }

                if (in_array('login', $actions, true)) {
                    Route::post('login', LoginController::class)
                        ->middleware('throttle:restify.login')
                        ->name('restify.login');
                }

                if (in_array('logout', $actions, true)) {
                    Route::post('logout', LogoutController::class)
                        ->middleware('auth:sanctum')
                        ->name('restify.logout');
                }

                if (in_array('verifyEmail', $actions, true)) {
                    Route::post('verify/{id}/{hash}', VerifyController::class)
                        ->middleware('throttle:restify.verify')
                        ->name('restify.verify');
                }

                if (in_array('forgotPassword', $actions, true)) {
                    Route::post('forgotPassword', ForgotPasswordController::class)
                        ->middleware('throttle:restify.forgotPassword')
                        ->name('restify.forgotPassword');
                }

                if (in_array('resetPassword', $actions, true)) {
                    Route::post('resetPassword', ResetPasswordController::class)
                        ->middleware('throttle:restify.resetPassword')
                        ->name('restify.resetPassword');
                }
            });
        });
    }

    protected function authRateLimiters(): void
    {
        $this->callAfterResolving(RateLimiter::class, function (RateLimiter $limiter): void {
            $this->registerRateLimiterUnlessDefined(
                $limiter,
                'restify.register',
                fn (Request $request): Limit => Limit::perMinute(self::AUTH_ATTEMPTS_PER_MINUTE)->by($request->ip())
            );

            $this->registerRateLimiterUnlessDefined(
                $limiter,
                'restify.login',
                fn (Request $request): array => [
                    Limit::perMinute(self::AUTH_ATTEMPTS_PER_MINUTE)->by('email:'.self::emailAndIpKey($request)),
                    Limit::perMinute(self::LOGIN_ATTEMPTS_PER_IP_PER_MINUTE)->by('ip:'.$request->ip()),
                ]
            );

            $this->registerRateLimiterUnlessDefined(
                $limiter,
                'restify.verify',
                fn (Request $request): Limit => Limit::perMinute(self::AUTH_ATTEMPTS_PER_MINUTE)->by($request->ip())
            );

            $this->registerRateLimiterUnlessDefined(
                $limiter,
                'restify.forgotPassword',
                fn (Request $request): Limit => Limit::perMinute(self::AUTH_ATTEMPTS_PER_MINUTE)->by($request->ip())
            );

            $this->registerRateLimiterUnlessDefined(
                $limiter,
                'restify.resetPassword',
                fn (Request $request): Limit => Limit::perMinute(self::AUTH_ATTEMPTS_PER_MINUTE)->by($request->ip())
            );
        });
    }

    protected function registerRateLimiterUnlessDefined(RateLimiter $limiter, string $name, Closure $callback): void
    {
        if ($limiter->limiter($name) === null) {
            $limiter->for($name, $callback);
        }
    }

    private static function emailAndIpKey(Request $request): string
    {
        $email = $request->input('email');

        return Str::lower(is_string($email) ? $email : '').'|'.$request->ip();
    }

    protected function routes(): void
    {
        /**
         * @var Kernel $kernel
         */
        $kernel = $this->app->make(Kernel::class);

        $kernel->pushMiddleware(RestifyInjector::class);

        // List routes when running artisan route:list
        if (App::runningInConsole() && ! App::runningUnitTests()) {
            app(RoutesBoot::class)->boot();
        }
    }

    protected function singleton(): void
    {
        if (! App::runningUnitTests()) {
            $this->app->singletonIf(RelatedDto::class, fn ($app) => new RelatedDto);
        }

        // Register MCP tools manager as singleton
        $this->app->singleton(McpToolsManager::class, function ($app) {
            return new McpToolsManager($app->make(BootMcpTools::class));
        });
    }
}
