<?php

namespace Binaryk\LaravelRestify\Actions;

use Binaryk\LaravelRestify\Http\Requests\ActionRequest;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Actions\JsonSchemaFromRulesAction;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Traits\AuthorizedToRun;
use Binaryk\LaravelRestify\Traits\AuthorizedToSee;
use Binaryk\LaravelRestify\Traits\Make;
use Binaryk\LaravelRestify\Traits\ProxiesCanSeeToGate;
use Binaryk\LaravelRestify\Traits\Visibility;
use Binaryk\LaravelRestify\Transaction;
use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use JsonSerializable;
use ReflectionMethod;
use ReturnTypeWillChange;

/**
 * Class Action
 *
 * @method JsonResponse handle(Request $request, Model|Collection<int, Model>|null $models = null, ?int $row = null)
 */
abstract class Action implements JsonSerializable
{
    use AuthorizedToRun;
    use AuthorizedToSee;
    use Make;
    use ProxiesCanSeeToGate;
    use Visibility;

    /**
     * Number of models into a chunk when action for 'all'.
     */
    public static int $chunkCount = 200;

    /**
     * Indicated if this action don't require any models.
     */
    public bool $standalone = false;

    /**
     * Indicates if Restify should skip the field default update behavior in case it's actionable field.
     */
    public bool $skipFieldFill = true;

    /**
     * @param  Builder<Model>|Relation<Model, Model, mixed>  $query
     * @return void
     */
    public static function indexQuery(RestifyRequest $request, $query)
    {
        //
    }

    /**
     * Action description, usually used in the UI or MCP.
     */
    public string $description = '';

    /**
     * @return string
     */
    public function name()
    {
        return Restify::humanize($this);
    }

    public function description(RestifyRequest $request): string
    {
        return $this->description;
    }

    /**
     * Get the URI key for the action.
     */
    public function uriKey(): string
    {
        if (property_exists(static::class, 'uriKey') && is_string(static::$uriKey)) {
            return static::$uriKey;
        }

        return Str::slug($this->name(), '-', null);
    }

    public static function guessUriKey(mixed $target): string
    {
        if ($target instanceof self) {
            return $target->uriKey();
        }

        return property_exists($target, 'uriKey')
            ? $target::$uriKey
            : Str::slug(Restify::humanize($target), '-', null);
    }

    /**
     * Get the payload available on the action.
     *
     *
     * @return array<string, mixed>
     *
     * @deprecated Use rules instead
     */
    public function payload(): array
    {
        return $this->rules();
    }

    /**
     * Validation rules to be applied before the action is called.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Make current action being standalone. No model query will be performed.
     */
    public function standalone(bool $standalone = true): self
    {
        $this->standalone = $standalone;

        return $this;
    }

    /**
     * Check if the action is standalone.
     */
    public function isStandalone(): bool
    {
        return $this->standalone;
    }

    //    abstract public function handle(ActionRequest $request, Collection $models): JsonResponse;

    /**
     * @return mixed
     */
    public function handleRequest(ActionRequest $request)
    {
        if (! method_exists($this, 'handle')) {
            throw new Exception('Missing handle method from the action.');
        }

        if ($this->isStandalone()) {
            $this->authorizeRun($request, null);

            return $this->runInTransaction($request, fn () => $this->handle($request));
        }

        $response = null;

        if (! $request->isForRepositoryRequest()) {
            $this->runIndexAction($request, function (Collection $models) use ($request, &$response) {
                /** @var Collection<int, Model> $models */
                foreach ($models as $model) {
                    $this->authorizeRun($request, $model);
                }

                $response = $this->handle($request, $models);

                $models->each(function (Model $model) {
                    //                        if (in_array(HasActionLogs::class, class_uses_recursive($model), true)) {
                    //                            Restify::actionLog()::forRepositoryAction($this, $model, $request->user())->save();
                    //                        }
                });
            });
        } else {
            $query = $request->scopedModelQuery();

            static::indexQuery($request, $query);

            $model = $query->firstOrFail();

            $this->authorizeRun($request, $model);

            $this->runInTransaction($request, function () use ($model, $request, &$response) {
                $response = $this->handle($request, $model);
            });
        }

        return $response;
    }

    /**
     * Run the callback in a transaction on the model's connection, nested inside one on the
     * action-log connection when they differ, so a failure rolls back both.
     */
    private function runInTransaction(ActionRequest $request, Closure $callback): mixed
    {
        $modelConnection = $request->model()->getConnection();
        $logConnection = Restify::actionLog()->getConnection();

        if ($logConnection->getName() === $modelConnection->getName()) {
            return Transaction::run($callback, connection: $modelConnection);
        }

        return Transaction::run(
            fn (): mixed => Transaction::run($callback, connection: $modelConnection),
            connection: $logConnection,
        );
    }

    /**
     * Run the index/'all' callback, chunk by chunk.
     *
     * Without run authorization, each chunk commits on its own, matching the pre-canRun
     * behavior. With run authorization (a canRun callback, or an overridden
     * authorizedToRun()), every chunk runs inside a single transaction so the owner's
     * all-or-nothing decision applies to the whole batch.
     */
    private function runIndexAction(ActionRequest $request, Closure $callback): void
    {
        if ($this->hasRunAuthorization()) {
            $this->runInTransaction($request, fn () => $request->collectRepositories($this, static::$chunkCount, $callback));

            return;
        }

        $request->collectRepositories($this, static::$chunkCount, function (Collection $models) use ($callback, $request) {
            $this->runInTransaction($request, fn () => $callback($models));
        });
    }

    /**
     * Determine if running this action is subject to per-model authorization, either
     * through a canRun callback or an authorizedToRun() override.
     */
    private function hasRunAuthorization(): bool
    {
        if ($this->runCallback !== null) {
            return true;
        }

        $declaringClass = (new ReflectionMethod($this, 'authorizedToRun'))->getDeclaringClass()->getName();

        return $declaringClass !== self::class;
    }

    public function skipFieldFill(RestifyRequest $request): bool
    {
        return $this->skipFieldFill;
    }

    /**
     * @return array<string, Type>
     */
    public function toolSchema(JsonSchema $schema): array
    {
        return app(JsonSchemaFromRulesAction::class)($schema, $this->rules());
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return array_merge([
            'name' => $this->name(),
            'description' => $this->description(app(RestifyRequest::class)),
            'destructive' => $this instanceof DestructiveAction,
            'uriKey' => $this->uriKey(),
            'payload' => $this->payload(),
        ]);
    }
}
