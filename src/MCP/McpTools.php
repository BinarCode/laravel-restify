<?php

namespace Binaryk\LaravelRestify\MCP;

use Illuminate\Support\Facades\Facade;

/**
 * Facade for MCP tools discovery and management.
 *
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<string, McpToolDefinition> all()
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<string, McpToolDefinition> category(string $category)
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<string, McpToolDefinition> repository(string $repositoryKey)
 * @method static McpToolDefinition|null find(string $name)
 * @method static void register(array<int, McpToolDefinition> $tools)
 * @method static bool canUse(string|object $tool)
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<string, McpToolDefinition> authorized()
 * @method static void setServer(\Binaryk\LaravelRestify\MCP\RestifyServer $server)
 * @method static \Binaryk\LaravelRestify\MCP\RestifyServer|null server()
 * @method static void clear()
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<array-key, \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<int, McpToolDefinition>> byCategory()
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<array-key, \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<int, McpToolDefinition>> byRepository()
 * @method static void rediscover()
 * @method static \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection<int, RepositorySummary> getAvailableRepositories(?string $search = null)
 * @method static RepositoryOperations getRepositoryOperations(string $repositoryKey)
 * @method static OperationDetails getOperationDetails(string $repositoryKey, string $operationType, ?string $operationName = null)
 * @method static \Laravel\Mcp\Response|\Laravel\Mcp\ResponseFactory executeOperation(string $repositoryKey, string $operationType, ?string $operationName, array<mixed> $parameters)
 *
 * @phpstan-import-type McpToolDefinition from \Binaryk\LaravelRestify\MCP\Collections\ToolsCollection
 * @phpstan-import-type RepositorySummary from McpToolsManager
 * @phpstan-import-type RepositoryOperations from McpToolsManager
 * @phpstan-import-type OperationDetails from McpToolsManager
 *
 * @see McpToolsManager
 */
class McpTools extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return McpToolsManager::class;
    }
}
