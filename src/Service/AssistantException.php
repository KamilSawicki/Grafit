<?php

declare(strict_types=1);

namespace App\Service;

final class AssistantException extends \RuntimeException
{
    public const string UNAVAILABLE = 'unavailable';
    public const string NO_KEY = 'no_key';
    public const string INVALID_KEY = 'invalid_key';
    public const string RATE_LIMIT = 'rate_limit';
    public const string TIMEOUT = 'timeout';
    public const string FAILED = 'failed';

    public function __construct(
        public readonly string $reason,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(\sprintf('The AI assistant cannot answer (%s).', $reason), previous: $previous);
    }
}
