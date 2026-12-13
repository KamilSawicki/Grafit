<?php

declare(strict_types=1);

namespace App\Ai;

use Mcp\Exception\ToolCallException;
use Symfony\AI\Agent\Toolbox\Exception\ToolExecutionExceptionInterface;
use Symfony\AI\Agent\Toolbox\ToolboxInterface;
use Symfony\AI\Agent\Toolbox\ToolResult;
use Symfony\AI\Platform\Result\ToolCall;

/**
 * Tells the model why a note tool refused the call, as the MCP server does.
 */
final class ToolErrorToolbox implements ToolboxInterface
{
    public function __construct(
        private readonly ToolboxInterface $inner,
    ) {}

    public function getTools(): array
    {
        return $this->inner->getTools();
    }

    public function execute(ToolCall $toolCall): ToolResult
    {
        try {
            return $this->inner->execute($toolCall);
        } catch (ToolExecutionExceptionInterface $exception) {
            $reason = $exception instanceof \Throwable ? $exception->getPrevious() : null;

            if (!$reason instanceof ToolCallException) {
                throw $exception;
            }

            return new ToolResult($toolCall, 'Error: '.$reason->getMessage());
        }
    }
}
