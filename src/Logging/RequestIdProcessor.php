<?php

declare(strict_types=1);

namespace App\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Adds the identifier the proxy gave the request, to match the entries with the access log.
 */
#[AsMonologProcessor]
final class RequestIdProcessor implements ProcessorInterface
{
    private const array HEADERS = ['Cf-Ray', 'X-Request-Id'];

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $request = $this->requestStack->getMainRequest();

        foreach (self::HEADERS as $header) {
            $id = $request?->headers->get($header);

            if ($id !== null && $id !== '') {
                return $record->with(extra: [...$record->extra, 'request_id' => $id]);
            }
        }

        return $record;
    }
}
