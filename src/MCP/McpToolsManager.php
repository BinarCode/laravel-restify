<?php

namespace Binaryk\LaravelRestify\MCP;

use Binaryk\LaravelRestify\Actions\Action;
use Binaryk\LaravelRestify\Getters\Getter;
use Binaryk\LaravelRestify\MCP\Bootstrap\BootMcpTools;
use Binaryk\LaravelRestify\MCP\Collections\ToolsCollection;
use Binaryk\LaravelRestify\MCP\Enums\OperationTypeEnum;
use Binaryk\LaravelRestify\Repositories\Repository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Manager class for MCP tools discovery and management.
 * This is the real implementation behind the McpTools facade.
 *
 * @phpstan-import-type McpToolDefinition from ToolsCollection
 *
 * @phpstan-type RepositorySummary array{
 *     name: string,
 *     label: string,
 *     description: string,
 *     model: string,
 *     operations: array<mixed>,
 *     actions_count: int,
 *     getters_count: int
 * }
 * @phpstan-type RepositoryOperations array{
 *     repository: string,
 *     label: string,
 *     description: string,
 *     operations: array<int, array{type: string, name: string, title: string, description: string, annotations: array<string, bool>}>,
 *     actions: array<int, array{type: string, name: string, tool_name: string, title: string, description: string, annotations: array<string, bool>}>,
 *     getters: array<int, array{type: string, name: string, tool_name: string, title: string, description: string, annotations: array<string, bool>}>
 * }
 * @phpstan-type OperationDetails array{
 *     operation: string,
 *     type: string,
 *     title: string,
 *     description: string,
 *     annotations: array<string, bool>,
 *     schema: array<string, mixed>
 * }
 */
class McpToolsManager
{
    /**
     * Discovered tools storage.
     *
     * @var array<string, McpToolDefinition>
     */
    protected array $discoveredTools = [];

    /**
     * The MCP server instance.
     */
    protected ?RestifyServer $server = null;

    /**
     * Whether tools have been discovered.
     */
    protected bool $discovered = false;

    public function __construct(
        protected BootMcpTools $bootstrap
    ) {}

    /**
     * Get all discovered tools.
     * Automatically discovers tools if not already done.
     *
     * @return ToolsCollection<string, McpToolDefinition>
     */
    public function all(): ToolsCollection
    {
        if (! $this->discovered) {
            $this->discover();
        }

        return ToolsCollection::make($this->discoveredTools);
    }

    /**
     * Discover all tools from all sources.
     */
    protected function discover(): void
    {
        $tools = $this->bootstrap->boot();
        $this->register($tools);
        $this->discovered = true;
    }

    /**
     * Register discovered tools.
     *
     * @param  array<int, McpToolDefinition>  $tools
     */
    public function register(array $tools): void
    {
        foreach ($tools as $tool) {
            $this->discoveredTools[$tool['name']] = $tool;
        }
    }

    /**
     * Get tools for a specific category.
     *
     * @return ToolsCollection<string, McpToolDefinition>
     */
    public function category(string $category): ToolsCollection
    {
        return $this->all()->where('category', $category);
    }

    /**
     * Get tools for a specific repository.
     *
     * @return ToolsCollection<string, McpToolDefinition>
     */
    public function repository(string $repositoryKey): ToolsCollection
    {
        return $this->all()->where('repository', $repositoryKey);
    }

    /**
     * Find a tool by name.
     *
     * @return McpToolDefinition|null
     */
    public function find(string $name): ?array
    {
        return $this->all()->firstWhere('name', $name);
    }

    /**
     * Check if user can use a tool (delegates to server's canUseTool method).
     */
    public function canUse(string|object $tool): bool
    {
        return $this->server()?->canUseTool($tool) ?? true;
    }

    /**
     * Get authorized tools for current user (filtered by permissions).
     *
     * @return ToolsCollection<string, McpToolDefinition>
     */
    public function authorized(): ToolsCollection
    {
        return $this->all()->filter(fn (array $tool): bool => $this->canUse($tool['instance']));
    }

    /**
     * Set the server instance.
     */
    public function setServer(RestifyServer $server): void
    {
        $this->server = $server;
    }

    /**
     * Get the server instance.
     */
    public function server(): ?RestifyServer
    {
        return $this->server;
    }

    /**
     * Clear all discovered tools and cache.
     */
    public function clear(): void
    {
        $this->discoveredTools = [];
        $this->discovered = false;
        $this->server = null;

        // Clear cache for both modes
        Cache::forget('restify.mcp.all_tools_metadata.direct');
        Cache::forget('restify.mcp.all_tools_metadata.wrapper');
        Cache::forget('restify.mcp.all_tools_metadata'); // Legacy key
    }

    /**
     * Get tools grouped by category.
     *
     * @return ToolsCollection<array-key, ToolsCollection<int, McpToolDefinition>>
     */
    public function byCategory(): ToolsCollection
    {
        return $this->all()->groupBy('category');
    }

    /**
     * Get tools grouped by repository.
     *
     * @return ToolsCollection<array-key, ToolsCollection<int, McpToolDefinition>>
     */
    public function byRepository(): ToolsCollection
    {
        return $this->all()
            ->filter(fn (array $tool): bool => isset($tool['repository']))
            ->groupBy('repository');
    }

    /**
     * Force rediscovery of tools (useful for testing).
     */
    public function rediscover(): void
    {
        $this->clear();
        $this->discover();
    }

    /**
     * Whether the MCP server is running in read-only mode.
     */
    public function isReadOnly(): bool
    {
        return (bool) config('restify.mcp.read_only', false);
    }

    /**
     * Get all available repositories with their MCP-enabled operations.
     *
     * @return ToolsCollection<int, RepositorySummary>
     */
    public function getAvailableRepositories(?string $search = null): ToolsCollection
    {
        // Get all repository tools from authorized tools
        $tools = $this->authorized()
            ->filter(fn (array $tool): bool => isset($tool['repository']));

        if ($this->isReadOnly()) {
            $tools = $tools->reject(fn (array $tool): bool => $tool['type']->isWrite());
        }

        $repositories = $tools
            ->groupBy('repository')
            ->map(function (mixed $group, int|string $repositoryKey): array {
                // groupBy() yields one collection of tools per repository, under a key PHP turns into an
                // int when the uri key is numeric.
                $tools = ToolsCollection::wrap($group);
                $repositoryKey = (string) $repositoryKey;
                $firstTool = $tools->first();

                // Count operations by type
                $operations = $tools->whereIn('type', [
                    OperationTypeEnum::index,
                    OperationTypeEnum::show,
                    OperationTypeEnum::store,
                    OperationTypeEnum::update,
                    OperationTypeEnum::delete,
                    OperationTypeEnum::profile,
                ])->pluck('type')->map(fn ($type) => $type->name)->values()->toArray();
                $actionsCount = $tools->where('type', OperationTypeEnum::action)->count();
                $gettersCount = $tools->where('type', OperationTypeEnum::getter)->count();

                // Get repository metadata from the first tool instance
                $firstInstance = $firstTool['instance'];

                /**
                 * @var Repository $repository
                 */
                $repository = method_exists($firstInstance, 'repository')
                    ? $firstInstance->repository()
                    : app(Repository::class);

                return [
                    'name' => $repositoryKey,
                    'label' => $firstTool['title'] ?? $repositoryKey,
                    'description' => $firstTool['description'] ?? '',
                    'model' => class_basename($repository::guessModelClassName()),
                    'operations' => $operations,
                    'actions_count' => $actionsCount,
                    'getters_count' => $gettersCount,
                ];
            })
            ->values();

        if ($search) {
            $search = strtolower($search);
            $repositories = $repositories->filter(function ($repo) use ($search) {
                return str_contains(strtolower($repo['name']), $search) ||
                    str_contains(strtolower($repo['label']), $search) ||
                    str_contains(strtolower($repo['description'] ?? ''), $search);
            });
        }

        return $repositories->values();
    }

    /**
     * Get all operations available for a specific repository.
     *
     * @return RepositoryOperations
     */
    public function getRepositoryOperations(string $repositoryKey): array
    {
        // Get all tools for this repository
        $tools = $this->repository($repositoryKey);

        if ($tools->isEmpty()) {
            throw new \InvalidArgumentException("Repository '{$repositoryKey}' does not have MCP tools enabled. Add the HasMcpTools trait to enable MCP support.");
        }

        // Filter by permissions
        $tools = $tools->filter(fn (array $tool): bool => $this->canUse($tool['instance']));

        if ($this->isReadOnly()) {
            $tools = $tools->reject(fn (array $tool): bool => $tool['type']->isWrite());
        }

        if ($tools->isEmpty()) {
            throw new \InvalidArgumentException("Repository '{$repositoryKey}' found, but you don't have permission to access any of its operations");
        }

        $firstTool = $tools->first();

        // Build operations list
        $operations = $tools->whereIn('type', [
            OperationTypeEnum::index,
            OperationTypeEnum::show,
            OperationTypeEnum::store,
            OperationTypeEnum::update,
            OperationTypeEnum::delete,
            OperationTypeEnum::profile,
        ])
            ->map(fn (array $tool): array => [
                'type' => $tool['type']->name,
                'name' => $tool['name'],
                'title' => $tool['title'],
                'description' => $tool['description'],
                'annotations' => $tool['type']->annotations(),
            ])
            ->values()
            ->toArray();

        // Build actions list
        $actions = $tools->where('type', OperationTypeEnum::action)
            ->map(fn (array $tool): array => [
                'type' => OperationTypeEnum::action->name,
                'name' => $tool['action']->uriKey(),
                'tool_name' => $tool['name'],
                'title' => $tool['title'],
                'description' => $tool['description'],
                'annotations' => OperationTypeEnum::action->annotations(),
            ])
            ->values()
            ->toArray();

        // Build getters list
        $getters = $tools->where('type', OperationTypeEnum::getter)
            ->map(fn (array $tool): array => [
                'type' => OperationTypeEnum::getter->name,
                'name' => $tool['getter']->uriKey(),
                'tool_name' => $tool['name'],
                'title' => $tool['title'],
                'description' => $tool['description'],
                'annotations' => OperationTypeEnum::getter->annotations(),
            ])
            ->values()
            ->toArray();

        return [
            'repository' => $repositoryKey,
            'label' => $firstTool['title'],
            'description' => $firstTool['description'],
            'operations' => $operations,
            'actions' => $actions,
            'getters' => $getters,
        ];
    }

    /**
     * Get detailed information about a specific operation.
     *
     * @return OperationDetails
     */
    public function getOperationDetails(string $repositoryKey, string $operationType, ?string $operationName = null): array
    {
        // Check if repository has MCP tools
        if ($this->repository($repositoryKey)->isEmpty()) {
            throw new \InvalidArgumentException("Repository '{$repositoryKey}' does not have MCP tools enabled. Add the HasMcpTools trait to enable MCP support.");
        }

        $operationTypeEnum = $this->resolveOperationType($repositoryKey, $operationType);

        // Find the tool
        $tool = $this->repository($repositoryKey)
            ->where('type', $operationTypeEnum)
            ->when($operationName && in_array($operationTypeEnum, [OperationTypeEnum::action, OperationTypeEnum::getter]), function ($collection) use ($operationName) {
                return $collection->filter(function ($tool) use ($operationName) {
                    if ($tool['type'] === OperationTypeEnum::action) {
                        return $tool['action']->uriKey() === $operationName;
                    }
                    if ($tool['type'] === OperationTypeEnum::getter) {
                        return $tool['getter']->uriKey() === $operationName;
                    }

                    return false;
                });
            })
            ->first();

        if (! $tool) {
            throw $this->operationNotFound($repositoryKey, $operationTypeEnum, $operationType, $operationName);
        }

        // Check permission
        if (! $this->canUse($tool['instance'])) {
            throw new AuthorizationException('Not authorized to access this operation');
        }

        if ($this->isReadOnly() && $tool['type']->isWrite()) {
            throw new AuthorizationException('This operation is disabled while the MCP server is in read-only mode');
        }

        // Get schema from the tool instance
        $schema = new JsonSchemaTypeFactory;
        $toolSchema = $tool['instance']->schema($schema);

        return [
            'operation' => $tool['name'],
            'type' => $tool['type']->name,
            'title' => $tool['title'],
            'description' => $tool['description'],
            'annotations' => $tool['type']->annotations(),
            'schema' => $toolSchema,
        ];
    }

    /**
     * Execute an operation with the provided parameters.
     *
     * @param  array<mixed>  $parameters
     */
    public function executeOperation(string $repositoryKey, string $operationType, ?string $operationName, array $parameters): Response|ResponseFactory
    {
        // Check if repository has MCP tools
        if ($this->repository($repositoryKey)->isEmpty()) {
            throw new \InvalidArgumentException("Repository '{$repositoryKey}' does not have MCP tools enabled. Add the HasMcpTools trait to enable MCP support.");
        }

        $operationTypeEnum = $this->resolveOperationType($repositoryKey, $operationType);

        // Find the tool
        $tool = $this->repository($repositoryKey)
            ->where('type', $operationTypeEnum)
            ->when($operationName && in_array($operationTypeEnum, [OperationTypeEnum::action, OperationTypeEnum::getter]), function ($collection) use ($operationName) {
                return $collection->filter(function ($tool) use ($operationName) {
                    if ($tool['type'] === OperationTypeEnum::action) {
                        return $tool['action']->uriKey() === $operationName;
                    }
                    if ($tool['type'] === OperationTypeEnum::getter) {
                        return $tool['getter']->uriKey() === $operationName;
                    }

                    return false;
                });
            })
            ->first();

        if (! $tool) {
            throw $this->operationNotFound($repositoryKey, $operationTypeEnum, $operationType, $operationName);
        }

        // Check permission before executing
        if (! $this->canUse($tool['instance'])) {
            throw new AuthorizationException('Not authorized to execute this operation');
        }

        if ($this->isReadOnly() && $operationTypeEnum->isWrite()) {
            throw new AuthorizationException('This operation is disabled while the MCP server is in read-only mode');
        }

        if (! in_array($operationTypeEnum, [
            OperationTypeEnum::index,
            OperationTypeEnum::show,
            OperationTypeEnum::store,
            OperationTypeEnum::update,
            OperationTypeEnum::delete,
            OperationTypeEnum::profile,
            OperationTypeEnum::action,
            OperationTypeEnum::getter,
        ], true)) {
            throw new \InvalidArgumentException("Invalid operation type: {$operationType}");
        }

        return $tool['instance']->handle(new Request($parameters));
    }

    /**
     * Resolve an operation type name to its enum case, or throw an error that tells
     * the caller the valid names and how to call repository actions and getters.
     *
     * @throws \InvalidArgumentException
     */
    private function resolveOperationType(string $repositoryKey, string $operationType): OperationTypeEnum
    {
        $operationTypeEnum = OperationTypeEnum::tryFromName($operationType);

        if ($operationTypeEnum !== null) {
            return $operationTypeEnum;
        }

        foreach ($this->repository($repositoryKey) as $tool) {
            $action = is_array($tool) ? ($tool['action'] ?? null) : null;
            $getter = is_array($tool) ? ($tool['getter'] ?? null) : null;

            $kind = match (true) {
                $action instanceof Action && $action->uriKey() === $operationType => 'action',
                $getter instanceof Getter && $getter->uriKey() === $operationType => 'getter',
                default => null,
            };

            if ($kind !== null) {
                $article = $kind === 'action' ? 'an' : 'a';

                throw new \InvalidArgumentException("\"{$operationType}\" is {$article} {$kind} on \"{$repositoryKey}\": call operation_type=\"{$kind}\", operation_name=\"{$operationType}\".");
            }
        }

        $validTypes = implode(', ', array_map(fn (OperationTypeEnum $case): string => $case->name, OperationTypeEnum::cases()));

        throw new \InvalidArgumentException("Unknown operation_type \"{$operationType}\". Valid operation types: {$validTypes}. Use operation_type \"action\" or \"getter\" with operation_name \"<uriKey>\" for repository actions and getters.");
    }

    /**
     * Build the error for an operation the repository does not have. An unknown action
     * or getter name lists the names of that kind the caller is allowed to use.
     */
    private function operationNotFound(string $repositoryKey, OperationTypeEnum $operationTypeEnum, string $operationType, ?string $operationName): \InvalidArgumentException
    {
        if (! $operationName || ! in_array($operationTypeEnum, [OperationTypeEnum::action, OperationTypeEnum::getter], true)) {
            return new \InvalidArgumentException("Operation '{$operationType}' not found for repository '{$repositoryKey}'");
        }

        $kind = $operationTypeEnum->name;

        $names = $this->repository($repositoryKey)
            ->where('type', $operationTypeEnum)
            ->map(function (mixed $tool) use ($kind): ?string {
                $operation = is_array($tool) ? ($tool[$kind] ?? null) : null;

                if (! $operation instanceof Action && ! $operation instanceof Getter) {
                    return null;
                }

                return is_object($tool['instance']) && $this->canUse($tool['instance']) ? $operation->uriKey() : null;
            })
            ->filter()
            ->values();

        $validNames = $names->isEmpty() ? 'none available to you' : $names->implode(', ');

        return new \InvalidArgumentException("Unknown {$kind} \"{$operationName}\" on \"{$repositoryKey}\". Valid {$kind} names: {$validNames}.");
    }
}
