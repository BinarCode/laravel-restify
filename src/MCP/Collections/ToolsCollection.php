<?php

namespace Binaryk\LaravelRestify\MCP\Collections;

use Binaryk\LaravelRestify\Actions\Action;
use Binaryk\LaravelRestify\Getters\Getter;
use Binaryk\LaravelRestify\MCP\Enums\OperationTypeEnum;
use Binaryk\LaravelRestify\MCP\Enums\ToolsCategoryEnum;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Tool;

/**
 * @phpstan-type McpToolDefinition array{
 *     type: OperationTypeEnum,
 *     name: string,
 *     title: string,
 *     description: string,
 *     class: class-string<Tool>,
 *     instance: Tool,
 *     repository?: string,
 *     category: string,
 *     action?: Action,
 *     getter?: Getter
 * }
 *
 * @template TKey of array-key
 *
 * @template-covariant TValue
 *
 * @extends Collection<TKey, TValue>
 */
class ToolsCollection extends Collection
{
    /**
     * @return self<TKey, array{name: string, title: string, description: string, category: string, type: mixed}>
     */
    public function toUi(): self
    {
        return $this->map(fn (array $tool): array => [
            'name' => $tool['name'],
            'title' => $tool['title'],
            'description' => $tool['description'],
            'category' => $tool['category'],
            'type' => $tool['type'] instanceof OperationTypeEnum ? $tool['type']->name : $tool['type'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return $this
     */
    public function pushTool(Tool $tool, string $repositoryKey, array $extra = []): self
    {
        return $this->push(array_merge([
            'type' => OperationTypeEnum::fromTool($tool),
            'name' => $tool->name(),
            'title' => $tool->title(),
            'description' => $tool->description(),
            'class' => get_class($tool),
            'instance' => $tool,
            'repository' => $repositoryKey,
            'category' => ToolsCategoryEnum::fromTool($tool)->value,
        ], $extra));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toSelectOptions(): array
    {
        return $this->groupBy('category')
            ->map(fn ($tools, $category) => [
                'category' => $category,
                'tools' => $tools->map(fn ($tool) => [
                    'name' => $tool['name'],
                    'description' => $tool['description'],
                ])->values(),
            ])
            ->values()
            ->toArray();
    }
}
