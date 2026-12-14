<?php

namespace Binaryk\LaravelRestify\Repositories;

use Binaryk\LaravelRestify\Actions\Action;
use Binaryk\LaravelRestify\Contracts\RestifySearchable;
use Binaryk\LaravelRestify\Eager\Related;
use Binaryk\LaravelRestify\Eager\RelatedCollection;
use Binaryk\LaravelRestify\Eager\ScopedRelatedItem;
use Binaryk\LaravelRestify\Exceptions\InstanceOfException;
use Binaryk\LaravelRestify\Exceptions\UnauthorizedException;
use Binaryk\LaravelRestify\Fields\BelongsToMany;
use Binaryk\LaravelRestify\Fields\EagerField;
use Binaryk\LaravelRestify\Fields\Field;
use Binaryk\LaravelRestify\Fields\FieldCollection;
use Binaryk\LaravelRestify\Getters\Getter;
use Binaryk\LaravelRestify\Http\Controllers\RestResponse;
use Binaryk\LaravelRestify\Http\Requests\RepositoryStoreBulkRequest;
use Binaryk\LaravelRestify\Http\Requests\RepositorySyncRequest;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpRequestable;
use Binaryk\LaravelRestify\MCP\Requests\McpStoreRequest;
use Binaryk\LaravelRestify\MCP\Requests\McpUpdateRequest;
use Binaryk\LaravelRestify\Models\Concerns\HasActionLogs;
use Binaryk\LaravelRestify\Models\CreationAware;
use Binaryk\LaravelRestify\Repositories\Concerns\InteractsWithAttachers;
use Binaryk\LaravelRestify\Repositories\Concerns\InteractsWithCache;
use Binaryk\LaravelRestify\Repositories\Concerns\InteractsWithModel;
use Binaryk\LaravelRestify\Repositories\Concerns\Mockable;
use Binaryk\LaravelRestify\Repositories\Concerns\Testing;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Services\Search\RepositorySearchService;
use Binaryk\LaravelRestify\Traits\CanonicalizesRelatedKeys;
use Binaryk\LaravelRestify\Traits\HasColumns;
use Binaryk\LaravelRestify\Traits\InteractWithSearch;
use Binaryk\LaravelRestify\Traits\PerformsQueries;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as EloquentBelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use Illuminate\Http\Resources\DelegatesToResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use JsonSerializable;
use ReturnTypeWillChange;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Repository base class for Laravel Restify.
 *
 * You can define the associated Eloquent model using either:
 *
 * 1. Modern approach with PHP attributes (recommended):
 * ```php
 * use Binaryk\LaravelRestify\Attributes\Model;
 *
 * #[Model(User::class)]
 * class UserRepository extends Repository
 * {
 *     // No need for static $model property
 * }
 * ```
 *
 * 2. Traditional approach with static property:
 * ```php
 * class UserRepository extends Repository
 * {
 *     public static string $model = User::class;
 * }
 * ```
 *
 * 3. Auto-guessing (fallback):
 * If no attribute or static property is defined, the model will be auto-guessed
 * from the repository class name (e.g., UserRepository → User model).
 *
 * @property string $type
 *
 * @method array<int|string, mixed> fieldsForIndex(RestifyRequest $request) Define fields for index operations. Override to customize field visibility on listing.
 * @method array<int|string, mixed> fieldsForShow(RestifyRequest $request) Define fields for show operations. Override to customize field visibility on detail view.
 * @method array<int|string, mixed> fieldsForStore(RestifyRequest $request) Define fields for store operations. Override to customize field availability on creation.
 * @method array<int|string, mixed> fieldsForUpdate(RestifyRequest $request) Define fields for update operations. Override to customize field availability on updates.
 * @method array<int|string, mixed> fieldsForStoreBulk(RestifyRequest $request) Define fields for bulk store operations. Override for bulk creation handling.
 * @method array<int|string, mixed> fieldsForUpdateBulk(RestifyRequest $request) Define fields for bulk update operations. Override for bulk update handling.
 * @method array<int|string, mixed> fieldsForGetter(RestifyRequest $request) Define fields for getter operations. Override to customize getter responses.
 * @method array<int|string, mixed> fieldsForMcpIndex(RestifyRequest $request) Define fields for MCP index operations. Override to optimize token usage for AI listing (saves 60-70% tokens).
 * @method array<int|string, mixed> fieldsForMcpShow(RestifyRequest $request) Define fields for MCP show operations. Override to provide focused fields for AI detail views (saves 40-50% tokens).
 * @method array<int|string, mixed> fieldsForMcpStore(RestifyRequest $request) Define fields for MCP store operations. Override to specify fields AI agents can use for creation.
 * @method array<int|string, mixed> fieldsForMcpUpdate(RestifyRequest $request) Define fields for MCP update operations. Override to limit fields AI agents can modify.
 * @method array<int|string, mixed> fieldsForMcpStoreBulk(RestifyRequest $request) Define fields for MCP bulk store operations. Override for efficient AI bulk creation.
 * @method array<int|string, mixed> fieldsForMcpUpdateBulk(RestifyRequest $request) Define fields for MCP bulk update operations. Override for efficient AI bulk updates.
 * @method array<int|string, mixed> fieldsForMcpGetter(RestifyRequest $request) Define fields for MCP getter operations. Override to provide analytical/computed fields for AI.
 */
class Repository implements JsonSerializable, RestifySearchable
{
    use CanonicalizesRelatedKeys;
    use ConditionallyLoadsAttributes;
    use DelegatesToResource;
    use HasColumns;
    use InteractsWithAttachers;
    use InteractsWithCache;
    use InteractsWithModel;
    use InteractWithFields;
    use InteractWithSearch;
    use Mockable;
    use PerformsQueries;
    use RepositoryEvents;
    use ResolvesActions;
    use ResolvesGetters;
    use Testing;
    use ValidatingTrait;
    use WithRoutePrefix;

    /**
     * The field a bulk update/delete row must carry to identify its model.
     * Always `id`, the wire contract - never the model's key/route key name.
     */
    final public const BULK_ID_FIELD = 'id';

    /**
     * This is named `resource` because of the forwarding properties from DelegatesToResource trait.
     */
    public Model $resource;

    public ?string $forMcp = null;

    /**
     * The list of relations available for the show or index.
     *
     * e.g. ?related=users
     *
     * @var array<array-key, mixed>
     */
    public static array $related;

    /**
     * The relationships that should be eager loaded when performing an index query.
     *
     * @var array<array-key, string>
     */
    public static array $with = [];

    /**
     * The list of searchable fields.
     *
     * @var array<array-key, mixed>
     */
    public static array $search = [];

    /**
     * The list of matchable fields.
     *
     * @var array<array-key, mixed>
     */
    public static array $match;

    /**
     * The list of fields to be sortable.
     *
     * @var array<array-key, mixed>
     */
    public static array $sort;

    /**
     * The list of fields that can be used for grouping.
     *
     * @var array<int, string>
     */
    public static array $groupBy = [];

    /**
     * Attribute that should be used for displaying a single model.
     */
    public static string $title = 'id';

    /**
     * Action description, usually used in the UI or MCP.
     */
    public static string $description = '';

    /**
     * Attribute that should be used for displaying the `id` in the json:format.
     */
    public static string $id = 'id';

    /**
     * Indicates if the repository should be globally searchable.
     */
    public static bool $globallySearchable = true;

    /**
     * The number of results to display in the global search.
     */
    public static int $globalSearchResults = 5;

    /**
     * The number of results to display when searching the resource using Scout.
     */
    public static int $scoutSearchResults = 200;

    /**
     * The list of middlewares for the current repository.
     *
     * @var array<array-key, mixed>
     */
    public static array $middleware = [];

    /**
     * The list of attach callable's.
     *
     * @var array<string, mixed>
     */
    public static array $attachers = [];

    /**
     * The list of detach callable's.
     *
     * @var array<string, mixed>
     */
    public static array $detachers = [];

    /**
     * Specify whether the repository could be accessed public.
     *
     * @var bool|array<array-key, mixed>
     */
    public static bool|array $public = false;

    /**
     * Indicates if the repository is serializing for an eager relationship.
     *
     * The $eagerState will reference to the parent that renders this via related.
     */
    private ?string $eagerState = null;

    /**
     * Extra fields attached to the repository. Useful when display pivot fields.
     *
     * @var array<int, Field>
     */
    public array $extraFields = [];

    /**
     * A collection of pivots for the nested relationships.
     *
     * @var PivotsCollection<array-key, Field>
     */
    private PivotsCollection $pivots;

    private ?Repository $parentRepository = null;

    /**
     * @var array<int, array{model: Model, fields: FieldCollection<int, Field>}>
     */
    private array $authorizedUpdateBulkActionFields = [];

    public function __construct()
    {
        $this->bootIfNotBooted();
        $this->ensureResourceExists();
    }

    /**
     * Boot all traits for the repository.
     */
    protected static function boot(): void
    {
        // Boot all traits that have a bootTrait method
        foreach (class_uses_recursive(static::class) as $trait) {
            $method = 'boot'.class_basename($trait);
            if (method_exists(static::class, $method)) {
                static::$method();
            }
        }
    }

    /**
     * Get the URI key for the repository.
     */
    public static function uriKey(): string
    {
        if (property_exists(static::class, 'uriKey') && is_string(static::$uriKey)) {
            return static::$uriKey;
        }

        $kebabWithoutRepository = Str::kebab(Str::replaceLast('Repository', '', class_basename(get_called_class())));

        /**
         * e.g. UserRepository => users
         * e.g. LaravelEntityRepository => laravel-entities.
         */
        return Str::plural($kebabWithoutRepository);
    }

    /**
     * Get the label for the resource.
     *
     * @return string
     */
    public static function label()
    {
        if (property_exists(static::class, 'label') && is_string(static::$label)) {
            return static::$label;
        }

        $title = Str::title(Str::replaceLast('Repository', '', class_basename(get_called_class())));

        return Str::plural($title);
    }

    /**
     * Get the value that should be displayed to represent the repository.
     */
    public function title(): string
    {
        return $this->{static::$title};
    }

    /**
     * Get the search result subtitle for the repository.
     */
    public function subtitle(): ?string
    {
        return null;
    }

    /**
     * This is the description used for the IndexTool MCP.
     */
    public static function description(RestifyRequest $request): string
    {
        if ($request instanceof McpStoreRequest) {
            $uriKey = static::uriKey();
            $modelName = class_basename(static::guessModelClassName());

            return "Create a new {$modelName} record in the {$uriKey} repository with the provided data.";
        }

        if ($request instanceof McpUpdateRequest) {
            $uriKey = static::uriKey();
            $modelName = class_basename(static::guessModelClassName());

            return "Update an existing {$modelName} record by ID in the {$uriKey} repository with the provided data.";
        }

        $modelName = class_basename(self::guessModelClassName());
        $table = self::newModel()->getTable();

        // Ai Agent description
        $description = "This repository manages the [{$modelName}] model, which corresponds to the [{$table}] table in the database. "
            .'It provides functionalities such as listing, searching, sorting, filtering, and relationship management. ';

        $potentialAttributesFromTable = implode(', ', self::newModel()->getFillable());

        if (empty($potentialAttributesFromTable)) {
            $potentialAttributesFromTable = implode(', ', self::newModel()->getConnection()
                ->getSchemaBuilder()
                ->getColumnListing($table));
        }

        if (! empty($potentialAttributesFromTable)) {
            $description .= " The model/table has the following attributes: {$potentialAttributesFromTable}.";
        }

        return static::$description !== ''
            ? static::$description
            : $description;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function filters(RestifyRequest $request): array
    {
        return [];
    }

    public function collectFields(RestifyRequest $request): FieldCollection
    {
        $method = 'fields';

        // MCP-specific field methods (highest priority)
        if ($request instanceof McpRequestable) {
            if ($request->isIndexRequest() && method_exists($this, 'fieldsForMcpIndex')) {
                $method = 'fieldsForMcpIndex';
            } elseif ($request->isShowRequest() && method_exists($this, 'fieldsForMcpShow')) {
                $method = 'fieldsForMcpShow';
            } elseif ($request->isUpdateRequest() && method_exists($this, 'fieldsForMcpUpdate')) {
                $method = 'fieldsForMcpUpdate';
            } elseif ($request->isStoreRequest() && method_exists($this, 'fieldsForMcpStore')) {
                $method = 'fieldsForMcpStore';
            } elseif ($request->isStoreBulkRequest() && method_exists($this, 'fieldsForMcpStoreBulk')) {
                $method = 'fieldsForMcpStoreBulk';
            } elseif ($request->isUpdateBulkRequest() && method_exists($this, 'fieldsForMcpUpdateBulk')) {
                $method = 'fieldsForMcpUpdateBulk';
            } elseif ($request->isGetterRequest() && method_exists($this, 'fieldsForMcpGetter')) {
                $method = 'fieldsForMcpGetter';
            }
        }

        // If no MCP method found, fall back to regular request-specific methods
        if ($method === 'fields') {
            if ($request->isIndexRequest() && method_exists($this, 'fieldsForIndex')) {
                $method = 'fieldsForIndex';
            }

            if ($request->isShowRequest() && method_exists($this, 'fieldsForShow')) {
                $method = 'fieldsForShow';
            }

            if ($request->isUpdateRequest() && method_exists($this, 'fieldsForUpdate')) {
                $method = 'fieldsForUpdate';
            }

            if ($request->isStoreRequest() && method_exists($this, 'fieldsForStore')) {
                $method = 'fieldsForStore';
            }

            if ($request->isStoreBulkRequest() && method_exists($this, 'fieldsForStoreBulk')) {
                $method = 'fieldsForStoreBulk';
            }

            if ($request->isUpdateBulkRequest() && method_exists($this, 'fieldsForUpdateBulk')) {
                $method = 'fieldsForUpdateBulk';
            }

            // Add missing getter support for regular requests too
            if ($request->isGetterRequest() && method_exists($this, 'fieldsForGetter')) {
                $method = 'fieldsForGetter';
            }
        }

        return FieldCollection::make(
            array_values($this->filter($this->{$method}($request)))
        )->merge(
            $this->extraFields($request)
        )->setRepository($this)
            ->assignComputedFieldLabels();
    }

    /**
     * @return array<int, Field>
     */
    public function extraFields(RestifyRequest $request): array
    {
        return $this->extraFields;
    }

    /**
     * @param  array<int, Field>  $fields
     */
    public function withExtraFields(array $fields): self
    {
        $this->extraFields = $fields;

        return $this;
    }

    /**
     * @param  PivotsCollection<array-key, Field>  $pivots
     */
    public function withPivots(PivotsCollection $pivots): self
    {
        $this->pivots = $pivots;

        return $this;
    }

    /**
     * @return PivotsCollection<array-key, Field>|null
     */
    public function getPivots(): ?PivotsCollection
    {
        return isset($this->pivots)
            ? $this->pivots
            : null;
    }

    /**
     * @param  Model  $resource
     */
    public function withResource($resource): self
    {
        $this->resource = $resource;

        return $this;
    }

    /**
     * Resolve repository with given model.
     */
    public static function resolveWith(Model $model): Repository
    {
        if (static::isMock()) {
            return clone static::getMock()?->withResource($model);
        }

        return resolve(static::class)->withResource($model);
    }

    /**
     * Handle dynamic static method calls into the method.
     *
     * @param  string  $method
     * @param  array<array-key, mixed>  $parameters
     * @return mixed
     */
    public static function __callStatic($method, $parameters)
    {
        return app(static::class)->$method(...$parameters);
    }

    /**
     * Forward calls to the model (getKey() for example).
     *
     * @param  string  $method
     * @param  array<array-key, mixed>  $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        return $this->forwardCallTo($this->model(), $method, $parameters);
    }

    /**
     * Defining custom routes.
     *
     * The prefix of this route is the uriKey (e.g. 'restify-api/orders'),
     * The namespace is Http/Controllers
     * Middlewares are the same from config('restify.middleware').
     *
     * However all options could be customized by passing an $options argument
     *
     * @param  array<string, mixed>  $attributes
     * @param  bool  $wrap  Choose the routes defined in the @routes method, should be wrapped in a group with attributes by default.
     *                      If true then all routes will be grouped in a configuration attributes passed by restify, otherwise
     *                      you should take care of that, by adding $router->group($attributes) in the @routes method
     * @return void
     */
    public static function routes(Router $router, array $attributes, $wrap = true)
    {
        $router->group($attributes, function () {
            // override for custom routes
        });
    }

    /**
     * Return the attributes list.
     *
     * Resolve all model fields through showCallback methods and exclude from the final response if
     * that is required by method
     *
     * @return array<array-key, mixed>
     */
    public function resolveShowAttributes(RestifyRequest $request)
    {
        if ($this instanceof Mergeable) {
            return $this->resolveMergeableAttributes($request, hiddenOnShow: true);
        }

        return $this->collectFields($request)
            ->forShow($request, $this)
            ->filter(fn (Field $field) => $field->authorize($request))
            ->tap(fn (FieldCollection $fields) => HiddenModelAttributes::warnAboutSerializedFields($this, $fields))
            ->each(fn (Field $field) => $field->resolveForShow($this))
            ->map(fn (Field $field) => $field->serializeToValue($request))
            ->mapWithKeys(fn ($value) => $value)
            ->all();
    }

    /**
     * Return the attributes list.
     *
     * @param  RestifyRequest  $request
     * @return array<array-key, mixed>
     */
    public function resolveIndexAttributes($request)
    {
        if ($this instanceof Mergeable) {
            return $this->resolveMergeableAttributes($request, hiddenOnShow: false);
        }

        // Resolve the show method, and attach the value to the array
        return $this
            ->collectFields($request)
            ->when(
                $this->hasCustomColumns(),
                fn (FieldCollection $fields) => $fields->inList($this->getColumns())
            )
            ->forIndex($request, $this)
            ->filter(fn (Field $field) => $field->authorize($request))
            ->when(
                $this->eagerState,
                fn ($items) => $items->filter(fn (Field $field) => ! $field instanceof EagerField)
            )
            ->tap(fn (FieldCollection $fields) => HiddenModelAttributes::warnAboutSerializedFields($this, $fields))
            ->each(fn (Field $field) => $field->resolveForIndex($this))
            ->map(fn (Field $field) => $field->serializeToValue($request))
            ->mapWithKeys(fn ($value) => $value)
            ->all();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function resolveMergeableAttributes(RestifyRequest $request, bool $hiddenOnShow): array
    {
        /** @var Collection<string, Field> $fieldsByAttribute */
        $fieldsByAttribute = $this->collectFields($request)->unique('attribute')->keyBy('attribute');

        return $this->modelAttributes($request)
            ->filter(function ($value, $attribute) use ($request, $fieldsByAttribute, $hiddenOnShow) {
                /** @var Field|null $field */
                $field = $fieldsByAttribute->get($attribute);

                if (is_null($field)) {
                    return true;
                }

                $isHidden = $hiddenOnShow
                    ? $field->isHiddenOnShow($request, $this)
                    : $field->isHiddenOnIndex($request, $this);

                return ! $isHidden && $field->authorize($request);
            })->all();
    }

    /**
     * @param  RestifyRequest  $request
     * @return array<string, mixed>|null
     */
    public function resolveShowMeta($request)
    {
        if ($request->boolean('withMeta')) {
            return $this->policyMeta($request);
        }

        if (! config('restify.repositories.serialize_show_meta')) {
            return null;
        }

        return $this->policyMeta($request);
    }

    /**
     * @return array<string, bool>
     */
    protected function policyMeta(Request $request): array
    {
        return [
            'authorizedToShow' => $this->authorizedToShow($request),
            'authorizedToStore' => static::authorizedToStore($request),
            'authorizedToUpdate' => $this->authorizedToUpdate($request),
            'authorizedToDelete' => $this->authorizedToDelete($request),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function resolveShowPivots(RestifyRequest $request): array
    {
        if (is_null($pivots = $this->getPivots())) {
            return [];
        }

        return $pivots
            ->filter(fn (Field $field) => $field->authorize($request))
            ->each(fn (Field $field) => $field->resolve($this))
            ->map(fn (Field $field) => $field->serializeToValue($request))
            ->mapWithKeys(fn ($value) => $value)
            ->all();
    }

    /**
     * @return array<array-key, mixed>
     */
    public function resolveIndexPivots(RestifyRequest $request): array
    {
        return $this->resolveShowPivots($request);
    }

    /**
     * Return a list with relationship for the current model.
     *
     * @param  RestifyRequest  $request
     * @return array<array-key, mixed>
     */
    public function resolveRelationships($request): array
    {
        if ($request instanceof McpRequestable) {
            $this->forMcp(get_class($request));
        }

        if (! $request->related()->hasRelated()) {
            return [];
        }

        return static::collectRelated()
            ->forRequest($request, $this)
            ->mapIntoRelated($request, $this)
            ->unserialized($request, $this)
            ->when($this->detectMcpRequest(), fn (RelatedCollection $collection) => $collection->forMcp($request, $this))
            ->map(fn (Related $related) => $related->resolve($request, $this)->getValue())
            ->map(function (mixed $items) {
                if ($items instanceof Collection) {
                    return $items->filter()->values();
                }

                return $items;
            })
            ->all();
    }

    /**
     * Returns the format of the metadata for individual item in the index response.
     *
     * @param  RestifyRequest  $request
     * @return array<string, mixed>|null
     */
    public function resolveIndexMeta($request)
    {
        if ($request->boolean('withMeta')) {
            return $this->policyMeta($request);
        }

        if (! config('restify.repositories.serialize_index_meta')) {
            return null;
        }

        return $this->policyMeta($request);
    }

    /**
     * Return a list with relationship for the current model.
     *
     * @param  RestifyRequest  $request
     * @return array<array-key, mixed>
     */
    public function resolveIndexRelationships($request)
    {
        return $this->resolveRelationships($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function indexAsArray(RestifyRequest $request): array
    {
        return $this->cacheIndex($request, function () use ($request) {
            return $this->performIndexAsArray($request);
        });
    }

    /**
     * Perform the actual index array generation logic.
     *
     * @return array<array-key, mixed>
     */
    protected function performIndexAsArray(RestifyRequest $request): array
    {
        // Preserve the request instance for the entire flow

        // Check if the model was set under the repository
        throw_if(
            $this->model() instanceof NullModel,
            InstanceOfException::because(__('Model is not defined in the repository.'))
        );

        $pagination = $request->pagination();

        /** *
         * Apply search, match, sort, related.
         *
         * @var LengthAwarePaginator<int, Model> $paginator
         */
        $paginator = RepositorySearchService::make()->search($request, $this)
            ->paginate(
                $pagination->resolvePerPage(static::$defaultPerPage),
                page: $pagination->resolvePage(),
            );

        $items = $this->indexCollection($request, $paginator->getCollection())->map(function (Model $value) {
            $repository = static::resolveWith($value);
            // Ensure each resolved repository maintains the original request

            return $repository;
        })->filter(function (self $repository) use ($request) {
            return $repository->authorizedToShow($request);
        })->values();

        $data = $items->map(fn (self $repository) => new ScopedRelatedItem(
            $repository->serializeForIndex($request)
        ))->all();

        $models = $items->map(fn (self $repository) => $repository->resource);

        $meta = $this->resolveIndexMainMeta(
            $request,
            $models,
            [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'path' => $paginator->path(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ]
        );

        $links = $this->resolveIndexLinks($request, $models, [
            'first' => $paginator->url(1),
            'next' => $paginator->nextPageUrl(),
            'path' => $paginator->path(),
            'prev' => $paginator->previousPageUrl(),
            'filters' => Restify::path(static::uriKey().'/filters'),
        ]);

        return $this->filter([
            'meta' => $this->when((bool) $meta, $meta),
            'links' => $this->when((bool) $links, $links),
            'data' => $data,
        ]);
    }

    /**
     * @return JsonResponse
     */
    public function index(RestifyRequest $request)
    {
        return response()->json(
            $this->indexAsArray($request)
        );
    }

    /**
     * @param  Collection<int, Model>  $items
     * @return Collection<int, Model>
     */
    public function indexCollection(RestifyRequest $request, Collection $items): Collection
    {
        return $items;
    }

    /**
     * @param  Collection<int, Model>  $items
     * @param  array<string, mixed>  $paginationMeta
     * @return array<string, mixed>|null
     */
    public function resolveIndexMainMeta(RestifyRequest $request, Collection $items, array $paginationMeta): ?array
    {
        return $paginationMeta;
    }

    /**
     * @param  Collection<int, Model>  $items
     * @param  array<string, mixed>  $links
     * @return array<string, mixed>|null
     */
    public function resolveIndexLinks(RestifyRequest $request, Collection $items, array $links): ?array
    {
        return $links;
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return array<array-key, mixed>
     */
    public function showAsArray(RestifyRequest $request, $repositoryId): array
    {
        return $this->serializeForShow($request);
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return JsonResponse
     */
    public function show(RestifyRequest $request, $repositoryId)
    {
        return data(
            $this->showAsArray($request, $repositoryId)
        );
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transactionFor(Model $model, Closure $callback): mixed
    {
        $modelConnection = $model->getConnection();

        if (! in_array(HasActionLogs::class, class_uses_recursive($model))) {
            return $modelConnection->transaction($callback);
        }

        $logConnection = Restify::actionLog()->getConnection();

        if ($logConnection->getName() === $modelConnection->getName()) {
            return $modelConnection->transaction($callback);
        }

        return $logConnection->transaction(fn (): mixed => $modelConnection->transaction($callback));
    }

    /**
     * @return JsonResponse
     */
    public function store(RestifyRequest $request)
    {
        $actionFields = $this
            ->collectFields($request)
            ->forStore($request, $this)
            ->withActions($request, $this)
            ->authorizedStore($request)
            ->authorizeActionsToSee($request);

        static::transactionFor($this->resource, function () use ($request, $actionFields) {
            static::fillFields(
                $request,
                $this->resource,
                $fields = $this->collectFields($request)
                    ->forStore($request, $this)
                    ->withoutActions($request, $this)
                    ->authorizedStore($request)
                    ->merge($this->collectFields($request)->forBelongsTo($request))
            );

            if ($request->isViaRepository()) {
                $this->resource = $request->viaQuery()->save($this->resource);
            } else {
                if ($this->resource instanceof CreationAware) {
                    $this->resource = $this->resource->createWithAttributes(
                        $this->resource->toArray()
                    );
                } else {
                    $this->resource->save();
                }
            }

            $fields->each(fn (Field $field) => $field->invokeAfter($request, $this->resource));

            $actionFields
                ->authorizeActionsToRun($request, $this->resource)
                ->each(fn (Field $field) => $field->actionHandler->handle($request, $this->resource));
        });

        if (method_exists(static::class, 'stored')) {
            call_user_func([static::class, 'stored'], $this->resource, $request);
        }

        return data($this->serializeForShow($request), 201, ['Location' => static::uriTo($this->resource)]);
    }

    /**
     * @return JsonResponse
     */
    public function storeBulk(RepositoryStoreBulkRequest $request)
    {
        $actionFieldsByRow = [];

        foreach ($request->collectInput()->keys() as $row) {
            $actionFieldsByRow[$row] = $request->forBulkRow($row, fn () => $this
                ->collectFields($request)
                ->forStoreBulk($request, $this)
                ->withActions($request, $this, $row)
                ->authorizedUpdateBulk($request)
                ->authorizeActionsToSee($request));
        }

        $entities = static::transactionFor(static::newModel(), function () use ($request, $actionFieldsByRow) {
            return $request->collectInput()
                ->map(fn (array $input, $row): Model => $request->forBulkRow($row, function () use ($request, $actionFieldsByRow, $row): Model {
                    $this->resource = static::newModel();

                    static::fillBulkFields(
                        $request,
                        $this->resource,
                        $fields = $this->collectFields($request)
                            ->forStoreBulk($request, $this)
                            ->withoutActions($request, $this)
                            ->authorizedUpdateBulk($request),
                        $row
                    );

                    $this->resource->save();

                    $fields->each(fn (Field $field) => $field->invokeAfter($request, $this->resource));

                    $actionFieldsByRow[$row]
                        ->authorizeActionsToRun($request, $this->resource)
                        ->each(fn (Field $field) => $field->actionHandler->handle($request, $this->resource, $row));

                    return $this->resource;
                }));
        });

        static::savedBulk($entities, $request);
        static::storedBulk($entities, $request);

        return data($entities);
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return JsonResponse
     */
    public function update(RestifyRequest $request, $repositoryId)
    {
        $actionFields = $this
            ->collectFields($request)
            ->forUpdate($request, $this)
            ->withActions($request, $this)
            ->authorizedUpdate($request)
            ->authorizeActions($request, $this->resource);

        static::transactionFor($this->resource, function () use ($request) {
            $fields = $this->collectFields($request)
                ->forUpdate($request, $this)
                ->withoutActions($request, $this)
                ->authorizedUpdate($request)
                ->merge($this->collectFields($request)->forBelongsTo($request));

            static::fillFields($request, $this->resource, $fields);

            $this->resource->save();

            return $fields;
        })->each(
            fn (Field $field) => $field->invokeAfter($request, $this->resource)
        );

        $actionFields->each(fn (Field $field) => $field->actionHandler->handle($request, $this->resource));

        return data($this->serializeForShow($request));
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return JsonResponse
     */
    public function patch(RestifyRequest $request, $repositoryId)
    {
        $keys = $request->json()->keys();

        $actionFields = $this
            ->collectFields($request)
            ->filter(
                fn (Field $field) => in_array($field->attribute, $keys),
            )
            ->forUpdate($request, $this)
            ->withActions($request, $this)
            ->authorizedPatch($request)
            ->authorizeActions($request, $this->resource);

        static::transactionFor($this->resource, function () use ($request, $keys) {
            $fields = $this->collectFields($request)
                ->filter(
                    fn (Field $field) => in_array($field->attribute, $keys),
                )
                ->forUpdate($request, $this)
                ->withoutActions($request, $this)
                ->authorizedPatch($request)
                ->merge($this->collectFields($request)->forBelongsTo($request));

            static::fillFields($request, $this->resource, $fields);

            if (in_array(HasActionLogs::class, class_uses_recursive($this->resource))) {
                Restify::actionLog()
                    ->forRepositoryUpdated($this->resource, $request->user())
                    ->save();
            }

            $this->resource->save();

            return $fields;
        })->each(
            fn (Field $field) => $field->invokeAfter($request, $this->resource)
        );

        $actionFields->each(fn (Field $field) => $field->actionHandler->handle($request, $this->resource));

        return data($this->serializeForShow($request));
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return JsonResponse
     */
    public function updateBulk(RestifyRequest $request, $repositoryId, int $row)
    {
        return $request->forBulkRow($row, fn () => $this->updateBulkRow($request, $row));
    }

    private function updateBulkRow(RestifyRequest $request, int $row): JsonResponse
    {
        $authorized = $this->authorizedUpdateBulkActionFields[$row] ?? null;
        unset($this->authorizedUpdateBulkActionFields[$row]);

        $actionFields = $authorized !== null && $authorized['model'] === $this->resource
            ? $authorized['fields']
            : $this->updateBulkActionFields($request, $row)->authorizeActions($request, $this->resource);

        $fields = $this->collectFields($request)
            ->forUpdateBulk($request, $this)
            ->withoutActions($request, $this)
            ->authorizedUpdateBulk($request);

        static::fillBulkFields($request, $this->resource, $fields, $row);

        $this->resource->save();

        $actionFields->each(fn (Field $field) => $field->actionHandler->handle($request, $this->resource, $row));

        return response()->json();
    }

    /**
     * @throws UnauthorizedException
     */
    public function authorizeUpdateBulkActions(RestifyRequest $request, int $row): void
    {
        $this->authorizedUpdateBulkActionFields[$row] = [
            'model' => $this->resource,
            'fields' => $request->forBulkRow($row, fn () => $this
                ->updateBulkActionFields($request, $row)
                ->authorizeActions($request, $this->resource)),
        ];
    }

    /**
     * @return FieldCollection<int, Field>
     */
    private function updateBulkActionFields(RestifyRequest $request, int $row): FieldCollection
    {
        return $this
            ->collectFields($request)
            ->forUpdateBulk($request, $this)
            ->withActions($request, $this, $row)
            ->authorizedUpdateBulk($request);
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return JsonResponse
     */
    public function deleteBulk(RestifyRequest $request, $repositoryId, int $row)
    {
        static::transactionFor($this->resource, function () use ($request) {
            if (in_array(HasActionLogs::class, class_uses_recursive($this->resource))) {
                Restify::actionLog()
                    ->forRepositoryDestroy($this->resource, $request->user())
                    ->save();
            }

            return $this->resource->delete();
        });

        return ok(code: 204);
    }

    /**
     * @param  string|int|null  $repositoryId
     * @param  Collection<int, Pivot>  $pivots
     * @return JsonResponse
     */
    public function attach(RestifyRequest $request, $repositoryId, Collection $pivots)
    {
        $eagerField = $this->authorizeBelongsToMany($request)->belongsToManyField($request);

        $eagerField->authorizeToAttach($request);

        $pivotConnection = $this->pivotConnection($pivots);

        $pivotConnection->transaction(function () use ($request, $pivots, $eagerField) {
            $fields = $eagerField->collectPivotFields()->filter(fn (
                $pivotField
            ) => $request->has($pivotField->attribute))->values();

            $pivots->map(function ($pivot) use ($request, $fields, $eagerField) {
                $eagerField->validate($request, $pivot);

                static::validatorForAttach($request)->validate();

                static::fillFields($request, $pivot, $fields);

                return $pivot;
            })->each->save();
        });

        return data($pivots, 201);
    }

    /**
     * @param  Collection<int, Pivot>  $pivots
     */
    private function pivotConnection(Collection $pivots): ConnectionInterface
    {
        $writer = $pivots->first() ?? $this->model();

        return $writer->getConnection();
    }

    /**
     * @param  string|int|null  $repositoryId
     * @param  Collection<int, mixed>  $pivots
     * @return JsonResponse
     */
    public function sync(RestifyRequest $request, $repositoryId, Collection $pivots)
    {
        $eagerField = $this->authorizeBelongsToMany($request)->belongsToManyField($request);

        if (! $eagerField) {
            throw new NotFoundHttpException('Belongs to many field not found.');
        }

        $relationship = $this->model()->{$eagerField->relation}();

        if (! $relationship instanceof EloquentBelongsToMany) {
            abort(JsonResponse::HTTP_BAD_REQUEST, "Relation [{$eagerField->relation}] on [".class_basename($this).'] must be a BelongsToMany or MorphToMany.');
        }

        $relatedPivotKeyName = $relationship->getRelatedPivotKeyName();

        $canonicalKeys = $request instanceof RepositorySyncRequest
            ? $request->resolveSyncRelatedModels($pivots)->map(fn (Model $relatedModel): int|string => $this->canonicalRelatedKey($relatedModel->getKey()))
            : $pivots;

        $eagerField->authorizeToSyncCanonicalKeys($request, $canonicalKeys);

        $syncValues = $canonicalKeys
            ->map(fn (mixed $relatedKey): mixed => $eagerField->initializePivot($request, $relationship, $relatedKey)->{$relatedPivotKeyName})
            ->all();

        $relationship->getQuery()->getConnection()->transaction(function () use ($request, $eagerField, $relationship, $relatedPivotKeyName, $syncValues): void {
            if ($eagerField->hasCustomDetachAuthorization()) {
                $this->authorizeSyncRemovals($request, $eagerField, $relationship, $relatedPivotKeyName, $syncValues);
            }

            $relationship->sync($syncValues);
        });

        return ok();
    }

    /**
     * @param  EloquentBelongsToMany<Model, Model>  $relationship
     * @param  array<array-key, mixed>  $syncValues
     */
    private function authorizeSyncRemovals(RestifyRequest $request, BelongsToMany $eagerField, EloquentBelongsToMany $relationship, string $relatedPivotKeyName, array $syncValues): void
    {
        $removedPivots = $relationship->newPivotQuery()
            ->whereNotIn($relatedPivotKeyName, $syncValues)
            ->lockForUpdate()
            ->get();

        foreach ($removedPivots as $attributes) {
            $eagerField->authorizeToDetach($request, $relationship->newExistingPivot((array) $attributes));
        }
    }

    /**
     * @param  string|int|null  $repositoryId
     * @param  Collection<int, Pivot>  $pivots
     * @return JsonResponse
     */
    public function detach(RestifyRequest $request, $repositoryId, Collection $pivots)
    {
        /** @var BelongsToMany $eagerField */
        $eagerField = $request->repository()::collectRelated()
            ->forManyToManyRelations($request)
            ->firstWhere('attribute', $request->relatedRepositoryKey());

        $pivotConnection = $this->pivotConnection($pivots);

        $deleted = $pivotConnection->transaction(function () use ($pivots, $eagerField, $request) {
            return $pivots
                ->map(function (Pivot $pivot) use ($eagerField, $request): bool {
                    if (! $eagerField->authorizeToDetach($request, $pivot)) {
                        return false;
                    }

                    return (bool) $pivot->delete();
                });
        });

        return data($deleted, 204);
    }

    /**
     * @param  string|int|null  $repositoryId
     * @return JsonResponse
     */
    public function destroy(RestifyRequest $request, $repositoryId)
    {
        $status = static::transactionFor($this->resource, function () {
            return $this->resource->delete();
        });

        static::deleted($status, $request);

        return ok(code: 204);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function allowToUpdate(RestifyRequest $request, $payload = null): self
    {
        $this->authorizeToUpdate($request);

        $validator = static::validatorForUpdate($request, $this, $payload);

        $validator->validate();

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function allowToPatch(RestifyRequest $request, $payload = null): self
    {
        $this->authorizeToUpdate($request);

        $validator = static::validatorForPatch($request, $this, $payload);

        $validator->validate();

        return $this;
    }

    /**
     * @param  Collection<int, Model>  $attachers
     */
    public function allowToAttach(RestifyRequest $request, Collection $attachers): self
    {
        $methodGuesser = 'attach'.Str::studly($request->relatedRepositoryKey());

        foreach ($attachers as $model) {
            $this->authorizeToAttach($request, $methodGuesser, $model);
        }

        return $this;
    }

    /**
     * @param  Collection<int, mixed>  $attachers
     */
    public function allowToSync(RestifyRequest $request, Collection $attachers): self
    {
        $methodGuesser = 'sync'.Str::studly($request->relatedRepositoryKey());

        $this->authorizeToSync($request, $methodGuesser, $attachers);

        return $this;
    }

    /**
     * @param  Collection<int, Model>  $attachers
     */
    public function allowToDetach(RestifyRequest $request, Collection $attachers): self
    {
        $methodGuesser = 'detach'.Str::studly($request->relatedRepositoryKey());

        foreach ($attachers as $model) {
            $this->authorizeToDetach($request, $methodGuesser, $model);
        }

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function allowToUpdateBulk(RestifyRequest $request, $payload = null): self
    {
        $this->authorizeToUpdateBulk($request);

        $validator = static::validatorForUpdateBulk($request, $this, $payload ? [$payload] : null);

        $validator->validate();

        return $this;
    }

    /**
     * @param  mixed  $payload
     */
    public function allowToDestroyBulk(RestifyRequest $request, $payload = null): self
    {
        $this->authorizeToDeleteBulk($request);

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function allowToStore(RestifyRequest $request, $payload = null): self
    {
        static::authorizeToStore($request);

        $validator = static::validatorForStoring($request, $payload);

        $validator->validate();

        return $this;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $payload
     * @param  int|string|null  $row
     */
    public function allowToBulkStore(RestifyRequest $request, $payload = null, $row = null): self
    {
        static::authorizeToStoreBulk($request);

        $validator = static::validatorForStoringBulk($request, $payload, $row);

        $validator->validate();

        return $this;
    }

    /**
     * @return $this
     */
    public function allowToDestroy(RestifyRequest $request)
    {
        $this->authorizeToDelete($request);

        return $this;
    }

    /**
     * @param  Request  $request
     * @return $this
     *
     * @throws AuthorizationException
     */
    public function allowToShow($request): self
    {
        $this->authorizeToShow($request);

        return $this;
    }

    /**
     * @param  Collection<int, Model>  $repositories
     * @param  RestifyRequest  $request
     * @return void
     */
    public static function storedBulk(Collection $repositories, $request)
    {
        //
    }

    /**
     * @param  Collection<int, Model>  $repositories
     * @param  RestifyRequest  $request
     * @return void
     */
    public static function updatedBulk(Collection $repositories, $request)
    {
        //
    }

    /**
     * @param  Collection<int, Model>  $repositories
     * @param  RestifyRequest  $request
     * @return void
     */
    public static function savedBulk(Collection $repositories, $request)
    {
        //
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $repositories
     * @param  RestifyRequest  $request
     * @return void
     */
    public static function deletedBulk(Collection $repositories, $request)
    {
        //
    }

    /**
     * @param  mixed  $model
     * @param  mixed  $request
     * @return void
     */
    public static function updated($model, $request)
    {
        //
    }

    /**
     * @param  bool|null  $status
     * @param  RestifyRequest  $request
     * @return void
     */
    public static function deleted($status, $request)
    {
        //
    }

    /**
     * @param  mixed  $content
     * @param  int  $status
     * @param  array<string, mixed>  $headers
     */
    public function response($content = '', $status = 200, array $headers = []): RestResponse
    {
        return new RestResponse($content, $status, $headers);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function serializeForShow(RestifyRequest $request): array
    {
        return $this->filter([
            'id' => $this->when(optional($this->resource)?->getKey(), fn () => $this->getId($request)),
            'type' => $this->when($type = $this->getType($request), $type),
            'attributes' => $request->isShowRequest() ? $this->resolveShowAttributes($request) : $this->resolveIndexAttributes($request),
            'relationships' => $this->when(value($related = $this->resolveRelationships($request)), $related),
            'meta' => $this->when(
                value($meta = $request->isShowRequest() ? $this->resolveShowMeta($request) : $this->resolveIndexMeta($request)),
                $meta
            ),
            'pivots' => $this->when(value($pivots = $this->resolveShowPivots($request)), $pivots),
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function serializeForIndex(RestifyRequest $request): array
    {
        $data = $this->filter([
            'id' => $this->when($id = $this->getId($request), $id),
            'type' => $this->when($type = $this->getType($request), $type),
            'attributes' => $this->when((bool) $attrs = $this->resolveIndexAttributes($request), $attrs),
            'relationships' => $this->when(value($related = $this->resolveIndexRelationships($request)), $related),
            'meta' => $this->when(value($meta = $this->resolveIndexMeta($request)), $meta),
            'pivots' => $this->when(value($pivots = $this->resolveIndexPivots($request)), $pivots),
        ]);

        return $data;
    }

    protected function getType(RestifyRequest $request): ?string
    {
        return isset(static::$type) && is_string(static::$type)
            ? static::$type
            : $this->model()->getTable();
    }

    protected function getId(RestifyRequest $request): ?string
    {
        if (! static::$id) {
            return null;
        }

        return collect($this->resource->getHidden())->contains(static::$id)
            ? null
            : $this->resource->getAttribute(static::$id);
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return $this->serializeForShow(
            $this->detectMcpRequest()
                ? app($this->detectMcpRequest())
                : app(RestifyRequest::class)
        );
    }

    /**
     * @return Collection<string, mixed>
     */
    private function modelAttributes(?Request $request = null): Collection
    {
        return collect(method_exists($this->resource, 'toArray') ? $this->resource->toArray() : []);
    }

    /**
     * Fill each field separately.
     *
     * @param  Collection<array-key, Field>  $fields
     * @return Collection<array-key, mixed>
     */
    protected static function fillFields(RestifyRequest $request, Model $model, Collection $fields)
    {
        return $fields->map(fn (Field $field) => $field->fillAttribute($request, $model));
    }

    /**
     * @param  Collection<array-key, Field>  $fields
     * @return Collection<array-key, mixed>
     */
    protected static function fillBulkFields(
        RestifyRequest $request,
        Model $model,
        Collection $fields,
        ?int $bulkRow = null
    ) {
        return $fields->map(function (Field $field) use ($request, $model, $bulkRow) {
            return $field->fillAttribute($request, $model, $bulkRow);
        });
    }

    public static function uriTo(Model $model): string
    {
        return Str::replaceFirst('//', '/', Restify::path().'/'.static::uriKey().'/'.$model->getKey());
    }

    /**
     * @return Collection<array-key, mixed>
     */
    public static function collectMiddlewares(RestifyRequest $request): Collection
    {
        return collect(static::$middleware);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getAttachers(): array
    {
        return static::$attachers;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getDetachers(): array
    {
        return static::$detachers;
    }

    public function eager(?EagerField $field = null): Repository
    {
        if (! $field) {
            $this->eagerState = false;

            return $this;
        }

        $this->forMcp($field->detectMcpRequest());
        $this->eagerState = $field->queryKeyThatRendered();
        $this->columns($field->getColumns());

        return $this;
    }

    public function isEagerState(): bool
    {
        return ! is_null($this->eagerState);
    }

    public function getEagerParent(): string
    {
        return $this->eagerState ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    public function restifyjsSerialize(RestifyRequest $request): array
    {
        return [
            'uriKey' => static::uriKey(),
            'related' => static::collectRelated(),
            'sort' => static::collectFilters('sortables'),
            'match' => static::collectFilters('matches'),
            'searchables' => static::collectFilters('searchables'),
            'actions' => $this->resolveActions($request)
                ->filter(fn (mixed $action) => $action instanceof Action)
                ->filter(fn (Action $action) => $action->isShownOnIndex(
                    $request,
                    $this
                ))->values(),
            'getters' => $this->resolveGetters($request)
                ->filter(fn (mixed $action) => $action instanceof Getter)
                ->filter(fn (Getter $action) => $action->isShownOnIndex(
                    $request,
                    $this
                ))->values(),
        ];
    }

    public static function usesScout(): bool
    {
        return in_array("Laravel\Scout\Searchable", class_uses_recursive(static::newModel()));
    }

    public static function serializer(): Serializer
    {
        return new Serializer(app(static::class));
    }

    public static function isPublic(): bool
    {
        return static::$public;
    }

    public function withParentRepository(Repository $repository): self
    {
        $this->parentRepository = $repository;

        return $this;
    }

    public function parentRepository(): ?Repository
    {
        return $this->parentRepository;
    }

    protected function ensureResourceExists(): self
    {
        if (! isset($this->resource)) {
            $this->resource = static::newModel();
        }

        return $this;
    }

    /**
     * @param  string|null  $forMcp
     */
    public function forMcp($forMcp): self
    {
        $this->forMcp = $forMcp;

        return $this;
    }

    public function detectMcpRequest(): ?string
    {
        return $this->forMcp;
    }
}
