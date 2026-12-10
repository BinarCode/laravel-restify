<?php

namespace Binaryk\LaravelRestify\Getters;

use Binaryk\LaravelRestify\Http\Requests\GetterRequest;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Actions\JsonSchemaFromRulesAction;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Traits\AuthorizedToRun;
use Binaryk\LaravelRestify\Traits\AuthorizedToSee;
use Binaryk\LaravelRestify\Traits\Make;
use Binaryk\LaravelRestify\Traits\ProxiesCanSeeToGate;
use Binaryk\LaravelRestify\Traits\Visibility;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use JsonSerializable;
use ReturnTypeWillChange;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function throw_unless;

/**
 * Class Getter
 *
 * @method Response|JsonResponse handle(RestifyRequest $request, ?Model $model = null)
 */
abstract class Getter implements JsonSerializable
{
    use AuthorizedToRun;
    use AuthorizedToSee;
    use Make;
    use ProxiesCanSeeToGate;
    use Visibility;

    /**
     * The route action array.
     *
     * @var array<string, mixed>
     */
    public $action;

    /**
     * Getter description, usually used in the UI or MCP.
     */
    public string $description = '';

    /**
     * @param  Builder<Model>|Relation<Model, Model, mixed>  $query
     */
    public static function indexQuery(RestifyRequest $request, $query): void
    {
        //
    }

    public function description(RestifyRequest $request): string
    {
        return $this->description;
    }

    /**
     * Validation rules to be applied to the getter parameters.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<string, Type>
     */
    public function toolSchema(JsonSchema $schema): array
    {
        return app(JsonSchemaFromRulesAction::class)($schema, $this->rules());
    }

    public function name(): string
    {
        return Restify::humanize($this);
    }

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
     * @throws Throwable
     */
    public function handleRequest(GetterRequest $request): Response
    {
        throw_unless(method_exists($this, 'handle'), new Exception('Missing handle method from the getter.'));

        if ($request->isForRepositoryRequest()) {
            $query = $request->scopedModelQuery();

            static::indexQuery($request, $query);

            $model = $query->firstOrFail();

            $this->authorizeRun($request, $model);

            return $this->handle($request, $model);
        }

        $this->authorizeRun($request, null);

        return $this->handle($request);
    }

    protected function authorizeRunMessage(): string
    {
        return 'Not authorized to run this getter.';
    }

    /**
     * @param  string|array<int, string>  $middleware
     */
    public function withoutMiddleware(string|array $middleware): self
    {
        $this->action['excluded_middleware'] = array_merge(
            (array) ($this->action['excluded_middleware'] ?? []),
            Arr::wrap($middleware)
        );

        return $this;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function excludedMiddleware(): array
    {
        return (array) ($this->action['excluded_middleware'] ?? []);
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return array_merge([
            'name' => $this->name(),
            'uriKey' => $this->uriKey(),
        ]);
    }
}
