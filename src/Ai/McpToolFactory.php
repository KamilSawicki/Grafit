<?php

declare(strict_types=1);

namespace App\Ai;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Discovery\DocBlockParser;
use Mcp\Capability\Discovery\SchemaGenerator;
use Symfony\AI\Agent\Toolbox\ToolFactoryInterface;
use Symfony\AI\Platform\Tool\ExecutionReference;
use Symfony\AI\Platform\Tool\Tool;
use Symfony\AI\Platform\Tool\ToolEffectHints;

/**
 * Offers the agent the methods marked with #[McpTool], described the same way the MCP server describes them.
 */
final class McpToolFactory implements ToolFactoryInterface
{
    private readonly SchemaGenerator $schemaGenerator;

    public function __construct()
    {
        $this->schemaGenerator = new SchemaGenerator(new DocBlockParser());
    }

    public function getTool(object|string $reference): iterable
    {
        $class = new \ReflectionClass($reference);

        foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(McpTool::class) as $attribute) {
                $tool = $attribute->newInstance();
                $annotations = $tool->annotations;

                yield new Tool(
                    new ExecutionReference($class->getName(), $method->getName()),
                    $tool->name ?? $method->getName(),
                    $tool->description ?? '',
                    $this->schemaGenerator->generate($method),
                    effectHints: new ToolEffectHints(
                        readOnlyHint: $annotations?->readOnlyHint,
                        destructiveHint: $annotations?->destructiveHint,
                        idempotentHint: $annotations?->idempotentHint,
                        openWorldHint: $annotations?->openWorldHint,
                    ),
                );
            }
        }
    }
}
