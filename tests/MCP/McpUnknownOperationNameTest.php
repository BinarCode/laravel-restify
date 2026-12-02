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

class McpUnknownOperationNameTest extends IntegrationTestCase
{
    use RefreshDatabase;

    private const ROUTE = '/test-unknown-operation-name';

    protected function setUp(): void
    {
        parent::setUp();

        config(['restify.mcp.mode' => 'wrapper']);

        Cache::partialMock()
            ->shouldReceive('remember')
            ->andReturnUsing(fn ($key, $ttl, $callback) => $callback())
            ->shouldReceive('flush')
            ->andReturn(true);

        Restify::repositories([UnknownNamePostRepository::class]);
    }

    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), [
            McpServiceProvider::class,
        ]);
    }

    public function test_unknown_action_name_lists_valid_action_names(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'unknown-name-posts',
            'operation_type' => 'action',
            'operation_name' => 'explode',
            'parameters' => [],
        ]);

        $this->assertSame(
            'Unknown action "explode" on "unknown-name-posts". Valid action names: publish-post-action, activate-action.',
            $this->assertInvalidOperation($response),
        );
    }

    public function test_unknown_getter_name_lists_valid_getter_names(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('get-operation-details', [
            'repository' => 'unknown-name-posts',
            'operation_type' => 'getter',
            'operation_name' => 'explode',
        ]);

        $this->assertSame(
            'Unknown getter "explode" on "unknown-name-posts". Valid getter names: posts-index-getter.',
            $this->assertInvalidOperation($response),
        );
    }

    public function test_unknown_action_name_does_not_leak_unauthorized_action_names(): void
    {
        Mcp::web(self::ROUTE, DenyActionsServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'unknown-name-posts',
            'operation_type' => 'action',
            'operation_name' => 'explode',
            'parameters' => [],
        ]);

        $message = $this->assertInvalidOperation($response);

        $this->assertSame(
            'Unknown action "explode" on "unknown-name-posts". Valid action names: none available to you.',
            $message,
        );
        $this->assertStringNotContainsString('publish-post-action', $message);
    }

    public function test_existing_action_the_caller_cannot_use_keeps_the_authorization_error(): void
    {
        Mcp::web(self::ROUTE, DenyActionsServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'unknown-name-posts',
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

    public function test_unknown_repository_returns_clear_error(): void
    {
        Mcp::web(self::ROUTE, RestifyServer::class);

        $response = $this->callTool('execute-operation', [
            'repository' => 'nope',
            'operation_type' => 'action',
            'operation_name' => 'explode',
            'parameters' => [],
        ]);

        $this->assertStringContainsString(
            "Repository 'nope' does not have MCP tools enabled",
            $this->assertInvalidOperation($response),
        );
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

    private function assertInvalidOperation(TestResponse $response): string
    {
        $response->assertOk();

        $this->assertArrayNotHasKey('error', $response->json(), 'Expected a tool error result, got a JSON-RPC error.');
        $this->assertTrue($response->json('result.isError'));

        $text = $response->json('result.content.0.text');
        $error = json_decode($text, true);

        $this->assertIsArray($error, "Tool error is not a structured error payload: {$text}");
        $this->assertSame('INVALID_OPERATION', $error['code']);

        return $error['error'];
    }
}

class UnknownNamePostRepository extends Repository
{
    use HasMcpTools;

    public static $model = Post::class;

    public static string $uriKey = 'unknown-name-posts';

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
}

class DenyActionsServer extends RestifyServer
{
    public function canUseTool(string|object $tool): bool
    {
        return ! $tool instanceof ActionTool;
    }
}
