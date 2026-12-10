<?php

namespace Binaryk\LaravelRestify\Fields;

use Binaryk\LaravelRestify\Fields\Concerns\CanLoadLazyRelationship;
use Binaryk\LaravelRestify\Fields\Concerns\CanMatch;
use Binaryk\LaravelRestify\Fields\Concerns\CanSearch;
use Binaryk\LaravelRestify\Fields\Concerns\CanSort;
use Binaryk\LaravelRestify\Fields\Concerns\HasAction;
use Binaryk\LaravelRestify\Fields\Concerns\ValidationMethods;
use Binaryk\LaravelRestify\Fields\Contracts\Matchable;
use Binaryk\LaravelRestify\Fields\Contracts\Sortable;
use Binaryk\LaravelRestify\Http\Requests\RepositoryStoreBulkRequest;
use Binaryk\LaravelRestify\Http\Requests\RepositoryStoreRequest;
use Binaryk\LaravelRestify\Http\Requests\RepositoryUpdateBulkRequest;
use Binaryk\LaravelRestify\Http\Requests\RepositoryUpdateRequest;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Concerns\FieldMcpSchemaDetection;
use Binaryk\LaravelRestify\MCP\Requests\McpRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpStoreBulkRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpStoreRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpUpdateBulkRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpUpdateRequest;
use Binaryk\LaravelRestify\Repositories\Repository;
use Binaryk\LaravelRestify\Traits\Make;
use Closure;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use JsonSerializable;
use ReturnTypeWillChange;

class Field extends OrganicField implements JsonSerializable, Matchable, Sortable
{
    use CanLoadLazyRelationship;
    use CanMatch;
    use CanSearch;
    use CanSort;
    use FieldMcpSchemaDetection;
    use HasAction;
    use Make;
    use ValidationMethods;

    /**
     * The resource associated with the field.
     *
     * @var Repository
     */
    public $repository;

    public Repository $parentRepository;

    /**
     * Column name of the field.
     *
     * @var string|callable|null
     */
    public $attribute;

    /**
     * Field value.
     *
     * @var mixed
     */
    public $value;

    /**
     * In case of the update, this will keep the previous value.
     *
     * @var mixed
     */
    public $valueBeforeUpdate;

    /**
     * Closure to resolve the index method.
     *
     * @var callable|null
     */
    private $indexCallback;

    /**
     * @var callable|null
     */
    public $showCallback;

    /**
     * Callback called when the value is filled, this callback will do not override the fill action.
     *
     * @var callable|null
     */
    public $storeCallback;

    /**
     * Callback called when the value is filled from a store bulk, this callback will do not override the fill action.
     *
     * @var callable|null
     */
    public $storeBulkCallback;

    /**
     * Callback called when update.
     *
     * @var callable|null
     */
    public $updateCallback;

    /**
     * Closure be used to resolve the field's value.
     *
     * @var callable|null
     */
    public $resolveCallback;

    /**
     * Callback called when trying to fill this attribute, this callback will override the storeCallback or updateCallback.
     *
     * Make sure you assign the attribute to the model over this callback.
     *
     * @var callable|null
     */
    public $fillCallback;

    /**
     * Closure be used for computed field.
     *
     * @var callable|null
     */
    protected $computedCallback;

    /**
     * Closure be used for the field's default value.
     *
     * @var mixed
     */
    protected $defaultCallback;

    /**
     * Closure be used for the field's default value when store/update.
     *
     * @var mixed
     */
    protected $valueCallback;

    /**
     * @var mixed
     */
    protected $fillDefaultCallback;

    /**
     * Closure be used to be called after the field value stored.
     *
     * @var callable|null
     */
    public $afterStoreCallback;

    /**
     * Closure be used to be called after the field value changed.
     *
     * @var callable|null
     */
    public $afterUpdateCallback;

    /**
     * @var string|callable|null
     */
    public $label;

    /**
     * @var callable|null
     */
    public $toolInputSchemaCallback = null;

    /**
     * Closure to modify the generated field description.
     */
    public ?Closure $descriptionCallback = null;

    /**
     * This is the resolved JsonSchema for the field during the MCP requests.
     */
    public ?JsonSchema $jsonSchema = null;

    /**
     * Create a new field.
     *
     * @param  string|callable|null  $attribute
     * @param  callable|null  $resolveCallback
     */
    public function __construct($attribute, callable|Closure|null $resolveCallback = null)
    {
        $this->attribute = $attribute;

        $this->resolveCallback = $resolveCallback;

        $this->default(null);

        if ($attribute instanceof Closure || (is_callable($attribute) && is_object($attribute))) {
            $this->computedCallback = $attribute;
            $this->attribute = 'Computed';
            $this->readonly();
        } else {
            $this->attribute = $attribute ?? str_replace(' ', '_', Str::lower($attribute));
            $this->label = $attribute;
        }
    }

    /**
     * @return $this
     */
    public function indexCallback(callable|Closure $callback)
    {
        $this->indexCallback = $callback;

        return $this;
    }

    /**
     * @param  Closure  $callback
     * @return $this
     */
    public function showCallback(callable|Closure $callback)
    {
        $this->showCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function storeCallback(callable|Closure $callback)
    {
        $this->storeCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function storeBulkCallback(callable|Closure $callback)
    {
        $this->storeBulkCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function updateCallback(callable|Closure $callback)
    {
        $this->updateCallback = $callback;

        return $this;
    }

    /**
     * Callback called when trying to fill this attribute, this callback will override the fill action, so make
     * sure you assign the attribute to the model over this callback.
     *
     * @param  Closure  $callback
     * @return $this
     */
    public function fillCallback(callable|Closure $callback)
    {
        $this->fillCallback = $callback;

        return $this;
    }

    /**
     * This is called after the fill and store callbacks.
     *
     * You can pass a callable or a value, and it will be attached to the model if no value provided otherwise.
     *
     * Imagine it's like `attributes` in the model.
     *
     * @return $this
     */
    public function defaultCallback(mixed $callback)
    {
        $this->fillDefaultCallback = $callback;

        return $this;
    }

    /**
     * Fill attribute with value from the request or delegate this action to the user defined callback.
     *
     * @param  Model  $model
     * @return mixed|void
     */
    public function fillAttribute(RestifyRequest $request, $model, ?int $bulkRow = null)
    {
        $this->resolveValueBeforeUpdate($request, $model);

        if (is_callable($this->fillCallback)) {
            return call_user_func(
                $this->fillCallback,
                $request,
                $model,
                $this->label ?? $this->attribute,
                $bulkRow
            );
        }

        if ($this->isHidden($request)) {
            return $this->fillAttributeFromValue(
                $request,
                $model,
                $this->label ?? $this->attribute
            );
        }

        $this->fillAttributeFromRequest(
            $request,
            $model,
            $this->label ?? $this->attribute,
            $bulkRow
        );

        $this->fillAttributeFromCallback(
            $request,
            $model,
            $this->label ?? $this->attribute,
            $bulkRow
        );

        $this->fillAttributeFromDefault(
            $request,
            $model,
            $this->label ?? $this->attribute
        );

        $this->fillAttributeFromValue(
            $request,
            $model,
            $this->label ?? $this->attribute
        );

        return $this;
    }

    /**
     * Fill the model with value from the request.
     *
     * @param  Model  $model
     * @param  string|callable|null  $attribute
     * @return void
     */
    protected function fillAttributeFromRequest(RestifyRequest $request, $model, $attribute, ?int $bulkRow = null)
    {
        $attribute = is_null($bulkRow)
            ? $attribute
            : "{$bulkRow}.{$attribute}";

        if (! ($request->exists($attribute) || $request->input($attribute))) {
            return;
        }

        tap(
            ($request->input($attribute) ?? $request[$attribute]),
            fn ($value) => $model->{$this->attribute} = $request->has($attribute)
                ? $value
                : $model->{$this->attribute}
        );
    }

    /**
     * Fill the model with value from the callback.
     *
     * @param  Model  $model
     * @param  string|callable|null  $attribute
     * @return void
     */
    protected function fillAttributeFromCallback(RestifyRequest $request, $model, $attribute, ?int $bulkRow = null)
    {
        if (is_callable($cb = $this->guessBeforeFillableCallable($request))) {
            $value = $request->input($attribute ?? $this->attribute);

            if ($this instanceof File) {
                $value = $request->file($attribute ?? $this->attribute);
            }

            $model->{$this->attribute} = $cb($value);
        }
    }

    /**
     * Fill the model with the value from value.
     *
     * @param  Model  $model
     * @param  string|callable|null  $attribute
     * @return Field
     */
    protected function fillAttributeFromValue(RestifyRequest $request, $model, $attribute)
    {
        if (! isset($this->valueCallback)) {
            return $this;
        }

        $model->{$attribute} = is_callable($this->valueCallback)
            ? call_user_func($this->valueCallback, $request, $model, $attribute)
            : $this->valueCallback;

        return $this;
    }

    /**
     * @param  Model  $model
     * @param  string|callable|null  $attribute
     * @return $this
     */
    protected function fillAttributeFromDefault(RestifyRequest $request, $model, $attribute)
    {
        if ($model->{$attribute}) {
            return $this;
        }

        if (! isset($this->fillDefaultCallback)) {
            return $this;
        }

        $model->{$attribute} = is_callable($this->fillDefaultCallback)
            ? call_user_func($this->fillDefaultCallback, $request, $model, $attribute)
            : $this->fillDefaultCallback;

        return $this;
    }

    /**
     * @return callable|string|null
     */
    public function getAttribute()
    {
        return $this->label ?? $this->attribute;
    }

    /**
     * Validation rules for store.
     *
     * @param  array<int|string, mixed>|Rule|string|Unique  $rules
     * @return $this
     */
    public function storingRules($rules)
    {
        $this->storingRules = ($rules instanceof Rule || is_string($rules) || $rules instanceof Unique) ? func_get_args() : $rules;

        return $this;
    }

    /**
     * @param  array<int|string, mixed>|Rule|string|Unique  $rules
     * @return $this
     */
    public function storeBulkRules($rules)
    {
        $this->storingBulkRules = ($rules instanceof Rule || is_string($rules) || $rules instanceof Unique) ? func_get_args() : $rules;

        return $this;
    }

    /**
     * @param  array<int|string, mixed>|Rule|string|Unique  $rules
     * @return $this
     */
    public function updateBulkRules($rules)
    {
        $this->updateBulkRules = ($rules instanceof Rule || is_string($rules) || $rules instanceof Unique) ? func_get_args() : $rules;

        return $this;
    }

    /**
     * Alias for storingRules - to maintain it consistent.
     *
     * @param  array<int|string, mixed>|Rule|string|Unique  $rules
     * @return $this
     */
    public function storeRules($rules)
    {
        return $this->storingRules($rules);
    }

    /**
     * Validation rules for update.
     *
     * @param  array<int|string, mixed>|Rule|string|Unique  $rules
     * @return $this
     */
    public function updatingRules($rules)
    {
        $this->updatingRules = ($rules instanceof Rule || is_string($rules) || $rules instanceof Unique) ? func_get_args() : $rules;

        return $this;
    }

    /**
     * Validation rules for store.
     *
     * @param  mixed  $rules
     * @return Field
     */
    public function rules($rules)
    {
        $newRules = ($rules instanceof Rule || is_string($rules) || $rules instanceof Unique) ? func_get_args() : $rules;

        if (! is_array($newRules)) {
            $newRules = [$newRules];
        }

        $this->rules = array_merge($this->rules, $newRules);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $messages
     * @return $this
     */
    public function messages(array $messages)
    {
        $this->messages = $messages;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeMessages(): array
    {
        $messages = [];

        foreach ($this->messages as $ruleFor => $message) {
            $messages[$this->getAttribute().'.'.$ruleFor] = $message;
        }

        return $messages;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getStoringRules(): array
    {
        return array_merge($this->rules, $this->storingRules);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getStoringBulkRules(): array
    {
        return array_merge($this->rules, $this->storingBulkRules);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getUpdatingRules(): array
    {
        return array_merge($this->rules, $this->updatingRules);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getUpdatingBulkRules(): array
    {
        return array_merge($this->rules, $this->updateBulkRules);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getRulesForRequest(RestifyRequest $request): array
    {
        $rules = [];

        if ($request instanceof McpStoreRequest || $request instanceof RepositoryStoreRequest) {
            $rules = $this->getStoringRules();
        }

        if ($request instanceof McpUpdateRequest || $request instanceof RepositoryUpdateRequest) {
            $rules = $this->getUpdatingRules();
        }

        if ($request instanceof McpUpdateBulkRequest || $request instanceof RepositoryUpdateBulkRequest) {
            $rules = $this->getUpdatingBulkRules();
        }

        if ($request instanceof McpStoreBulkRequest || $request instanceof RepositoryStoreBulkRequest) {
            $rules = $this->getStoringBulkRules();
        }

        return $rules;
    }

    /**
     * Determine if the attribute is computed.
     *
     * @return bool
     */
    public function computed()
    {
        return (is_callable($this->attribute) && ! is_string($this->attribute)) ||
            is_callable($this->computedCallback);
    }

    /**
     * Resolve the attribute's value for display.
     *
     * @param  mixed  $repository
     * @param  string|callable|null  $attribute
     * @return $this
     */
    public function resolveForShow($repository, $attribute = null)
    {
        $attribute = $attribute ?? $this->attribute;

        if (is_callable($this->computedCallback)) {
            $this->value = call_user_func($this->computedCallback, $repository);

            return $this;
        }

        if (! $this->showCallback) {
            $this->resolve($repository, $attribute);
        } elseif (is_callable($this->showCallback)) {
            tap(
                $this->value ?? $this->resolveAttribute($repository, $attribute),
                function ($value) use ($repository, $attribute) {
                    $this->value = call_user_func($this->showCallback, $value, $repository, $attribute);
                }
            );
        }

        return $this;
    }

    /**
     * @param  mixed  $repository
     * @param  string|callable|null  $attribute
     * @return $this
     */
    public function resolveForIndex($repository, $attribute = null)
    {
        $this->repository = $repository;

        $attribute = $attribute ?? $this->attribute;

        if (is_callable($this->computedCallback)) {
            $this->value = call_user_func($this->computedCallback, $repository);

            return $this;
        }

        if (! $this->indexCallback) {
            $this->resolve($repository, $attribute);
        } elseif (is_callable($this->indexCallback)) {
            tap(
                $this->value ?? $this->resolveAttribute($repository, $attribute),
                function ($value) use ($repository, $attribute) {
                    $this->value = call_user_func($this->indexCallback, $value, $repository, $attribute);
                }
            );
        }

        return $this;
    }

    /**
     * @param  mixed  $repository
     * @param  string|callable|null  $attribute
     * @return $this
     */
    public function resolve($repository, $attribute = null)
    {
        $this->repository = $repository;

        $attribute = $attribute ?? $this->attribute;

        if (is_callable($this->computedCallback)) {
            $this->value = call_user_func($this->computedCallback, $repository);

            return $this;
        }

        if (! $this->resolveCallback) {
            $this->value = $this->resolveAttribute($repository, $attribute);
        } elseif (is_callable($this->resolveCallback)) {
            tap($this->resolveAttribute($repository, $attribute), function ($value) use ($repository, $attribute) {
                $this->value = call_user_func($this->resolveCallback, $value, $repository, $attribute);
            });
        }

        return $this;
    }

    /**
     * Resolve the given attribute from the given repository.
     *
     * @param  mixed  $repository
     * @param  string|callable|null  $attribute
     * @return mixed
     */
    protected function resolveAttribute($repository, $attribute)
    {
        return data_get($repository, str_replace('->', '.', $attribute));
    }

    /**
     * @param  mixed  $repository
     * @return void
     */
    protected function resolveValueBeforeUpdate(RestifyRequest $request, $repository)
    {
        if ($request->isUpdateRequest()) {
            $this->valueBeforeUpdate = $this->resolveAttribute($repository, $this->attribute);
        }
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return with(app(RestifyRequest::class), function ($request) {
            return [
                'attribute' => $this->label ?? $this->attribute,
                'value' => $this->value ?? $this->resolveDefaultValue($request),
            ];
        });
    }

    /**
     * @param  string|callable|null  $label
     * @return $this
     */
    public function label($label)
    {
        $this->label = $label;

        return $this;
    }

    /**
     * @param  RestifyRequest  $request
     */
    public function serializeToValue($request)
    {
        return [
            $this->label ?? $this->attribute => $this->value ?? $this->resolveDefaultValue($request),
        ];
    }

    /**
     * Set the callback to be used for determining the field's default value.
     *
     * @param  mixed  $callback
     * @return $this
     */
    public function default($callback)
    {
        $this->defaultCallback = $callback;

        return $this;
    }

    /**
     * Resolve the default value for the field.
     *
     * @return callable|mixed
     */
    protected function resolveDefaultValue(RestifyRequest $request)
    {
        if (is_null($this->value) && is_callable($this->defaultCallback)) {
            return call_user_func($this->defaultCallback, $request);
        }

        return $this->defaultCallback;
    }

    /**
     * Define the callback that should be used to resolve the field's value.
     *
     * @return $this
     */
    public function resolveCallback(callable $resolveCallback)
    {
        $this->resolveCallback = $resolveCallback;

        return $this;
    }

    /**
     * @return $this
     */
    public function afterUpdate(callable|Closure $callback)
    {
        $this->afterUpdateCallback = $callback;

        return $this;
    }

    /**
     * @return $this
     */
    public function afterStore(callable|Closure $callback)
    {
        $this->afterStoreCallback = $callback;

        return $this;
    }

    public function invokeAfter(RestifyRequest $request, Model $model): void
    {
        if ($request->isStoreRequest() && is_callable($this->afterStoreCallback)) {
            call_user_func(
                $this->afterStoreCallback,
                data_get($model, $this->attribute),
                $model,
                $request
            );
        }

        if ($request->isUpdateRequest() && is_callable($this->afterUpdateCallback)) {
            call_user_func(
                $this->afterUpdateCallback,
                $this->resolveAttribute($model, $this->attribute),
                $this->valueBeforeUpdate,
                $model,
                $request
            );
        }
    }

    /**
     * Indicate whatever the input is hidden or not.
     *
     * @param  bool  $callback
     * @return $this
     */
    public function hidden($callback = true)
    {
        $this->hideFromIndex($callback)
            ->hideFromShow($callback);

        $this->hiddenCallback = $callback;

        return $this;
    }

    /**
     * Force set values when store/update.
     *
     * @param  callable|string  $value
     * @return $this
     */
    public function value($value)
    {
        $this->valueCallback = $value;

        return $this;
    }

    /**
     * @param  callable|string  $value
     * @return $this
     *
     * @deprecated
     */
    public function append($value)
    {
        return $this->value($value);
    }

    public function setRepository(Repository $repository): Field
    {
        $this->repository = $repository;

        return $this;
    }

    public function setParentRepository(Repository $repository): Field
    {
        $this->parentRepository = $repository;

        return $this;
    }

    private function guessBeforeFillableCallable(RestifyRequest $request): Closure|callable|null
    {
        if ($request->isUpdateRequest()) {
            return $this->updateCallback;
        }

        if ($request->isStoreBulkRequest()) {
            return $this->storeBulkCallback;
        }

        return $this->storeCallback;
    }

    public function file(): File
    {
        return File::make($this->attribute);
    }

    public function image(): Image
    {
        return Image::make($this->attribute);
    }

    /**
     * Set a custom callback for defining the tool schema.
     *
     * @return $this
     */
    public function toolSchema(callable|Closure $callback): self
    {
        $this->toolInputSchemaCallback = $callback;

        return $this;
    }

    /**
     * Set a callback to modify the generated field description.
     *
     * @return $this
     */
    public function description(string|callable|Closure $callback): self
    {
        if (is_string($callback)) {
            $this->descriptionCallback = fn () => $callback;

            return $this;
        }

        $this->descriptionCallback = $callback;

        return $this;
    }

    public function jsonSchema(): ?JsonSchema
    {
        return $this->jsonSchema;
    }

    public function resolveJsonSchema(JsonSchema $parentSchema, McpRequest $request, Repository $repository): self
    {
        if (is_callable($this->toolInputSchemaCallback)) {
            $result = call_user_func($this->toolInputSchemaCallback, $parentSchema, $repository, $this);
            if ($result instanceof Type) {
                $this->jsonSchema = $result;

                return $this;
            }
        }

        if ($this->computed() && ! $this->resolveCallback) {
            return $this;
        }

        if ($this->isReadonly(app(McpRequest::class))) {
            return $this;
        }

        $this->jsonSchema = $this->guessFieldType($request);

        $description = $this->getDescription($request, $repository);

        $this->jsonSchema->description($description);

        return $this;
    }
}
