<?php

namespace Binaryk\LaravelRestify\Tests\MCP;

use Binaryk\LaravelRestify\Fields\Field;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\MCP\Concerns\HasMcpTools;
use Binaryk\LaravelRestify\MCP\RestifyServer;
use Binaryk\LaravelRestify\MCP\Tools\Operations\ActionTool;
use Binaryk\LaravelRestify\Repositories\Repository;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\Getters\PostsIndexGetter;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\Post;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\PublishPostAction;
use Binaryk\LaravelRestify\Tests\Fixtures\User\ActivateAction;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\McpServiceProvider;

class McpInvalidOperationTest extends IntegrationTestCase
{
    use RefreshDatabase;

    private const ROUTE = '/test-invalid-operation';

    protected function setUp(): void
    {
        parent::setUp();

        config(['restify.mcp.mode' => 'wrapper']);

        Cache::partialMock()
            ->shouldReceive('remember')
            ->andReturnUsing(fn ($key, $ttl, $callback) => $callback())
            ->shouldReceive('flush')
            ->andReturn(true);

        $repository = new class extends Repository
        {
            use HasMcpTools;

            public static $model = Post::class;

            public static string $uriKey = 'invalid-op-posts';

            public function fields(RestifyRequest $request): array
            {
                return [
                    Field::make('title'),
                ];
            }

            public function actions(RestifyRequest $request): array
            {
                return [
                    PublishPostAction::new(),
                    ActivateAction::new(),
                ];
            }

            public function getters(RestifyRequest $request): array
            {
                return [
                    PostsIndexGetter::new(),
                ];
            }

            public function mcpAllowsActions(): bool
            {
                return true;
            }

            public function mcpAllowsGetters(): bool
            {
                return true;
            }
        };

        Restify::repositories([$repository::class]);
    }

    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), [
            McpServiceProvider::class,
        ]);
    }

    public function test_execute_operation_with_unknown_operation_type_returns_clear_error(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'crud',
            'parameters' => [],
        ]);

        $error = $this->assertToolError($response);

        $this->assertSame(
            "Unknown operation_type 'crud' for repository 'invalid-op-posts'. Valid operation_type values: index, action, getter.",
            $error['error'],
        );
    }

    public function test_get_operation_details_with_unknown_operation_type_returns_clear_error(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('get-operation-details', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'crud',
        ]);

        $error = $this->assertToolError($response);

        $this->assertSame(
            "Unknown operation_type 'crud' for repository 'invalid-op-posts'. Valid operation_type values: index, action, getter.",
            $error['error'],
        );
    }

    public function test_internal_operation_types_are_not_accepted(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'wrapper',
            'parameters' => [],
        ]);

        $error = $this->assertToolError($response);

        $this->assertStringContainsString("Unknown operation_type 'wrapper'", $error['error']);
    }

    public function test_operation_type_the_repository_does_not_expose_is_rejected(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'delete',
            'parameters' => ['id' => '1'],
        ]);

        $error = $this->assertToolError($response);

        $this->assertSame(
            "Unknown operation_type 'delete' for repository 'invalid-op-posts'. Valid operation_type values: index, action, getter.",
            $error['error'],
        );
    }

    public function test_unknown_repository_returns_clear_error(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'nope',
            'operation_type' => 'crud',
            'parameters' => [],
        ]);

        $error = $this->assertToolError($response);

        $this->assertStringContainsString("Repository 'nope' does not have MCP tools enabled", $error['error']);
    }

    public function test_unknown_action_name_lists_valid_action_names(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'action',
            'operation_name' => 'explode',
            'parameters' => [],
        ]);

        $error = $this->assertToolError($response);

        $this->assertSame(
            "Unknown action 'explode' for repository 'invalid-op-posts'. Valid action names: publish-post-action, activate-action.",
            $error['error'],
        );
    }

    public function test_unknown_getter_name_lists_valid_getter_names(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('get-operation-details', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'getter',
            'operation_name' => 'explode',
        ]);

        $error = $this->assertToolError($response);

        $this->assertSame(
            "Unknown getter 'explode' for repository 'invalid-op-posts'. Valid getter names: posts-index-getter.",
            $error['error'],
        );
    }

    public function test_unknown_action_name_does_not_leak_unauthorized_action_names(): void
    {
        Mcp::web(self::ROUTE, DenyActionsServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'action',
            'operation_name' => 'explode',
            'parameters' => [],
        ]);

        $error = $this->assertToolError($response);

        $this->assertSame(
            "Unknown action 'explode' for repository 'invalid-op-posts'. Valid action names: none available to you.",
            $error['error'],
        );

        $this->assertStringNotContainsString('publish-post-action', $error['error']);
    }

    public function test_existing_action_the_caller_cannot_use_keeps_the_authorization_error(): void
    {
        Mcp::web(self::ROUTE, DenyActionsServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'action',
            'operation_name' => 'publish-post-action',
            'parameters' => [],
        ]);

        $response->assertOk();

        $this->assertArrayNotHasKey('error', $response->json());

        $this->assertTrue($response->json('result.isError'));

        $error = json_decode($response->json('result.content.0.text'), true);

        $this->assertSame('AUTHORIZATION_ERROR', $error['code']);
        $this->assertStringNotContainsString('Unknown action', $error['error']);
    }

    public function test_valid_operation_still_succeeds(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('get-operation-details', [
            'repository' => 'invalid-op-posts',
            'operation_type' => 'index',
        ]);

        $response->assertOk();

        $this->assertArrayNotHasKey('error', $response->json());

        $result = json_decode($response->json('result.content.0.text'), true);

        $this->assertTrue($result['success']);
        $this->assertSame('index', $result['type']);
    }

    private function callTool(string $name, array $arguments): TestResponse
    {
        return $this->postJson(self::ROUTE, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => $name,
                'arguments' => $arguments,
            ],
        ]);
    }

    private function assertToolError(TestResponse $response): array
    {
        $response->assertOk();

        $this->assertArrayNotHasKey('error', $response->json(), 'Expected a tool error result, got a JSON-RPC error: '.json_encode($response->json('error')));

        $this->assertTrue($response->json('result.isError'));

        $error = json_decode($response->json('result.content.0.text'), true);

        $this->assertIsArray($error, 'Expected a JSON tool error, got: '.$response->json('result.content.0.text'));

        $this->assertSame('INVALID_OPERATION', $error['code']);

        return $error;
    }
}

class DenyActionsServer extends RestifyServer
{
    public function canUseTool(string|object $tool): bool
    {
        return ! $tool instanceof ActionTool;
    }
}
