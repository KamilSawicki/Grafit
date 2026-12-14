<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enum\AiProvider;
use Symfony\AI\Platform\PlatformInterface;

interface AiPlatformFactory
{
    /** Seconds a platform waits for the next bytes of a response. */
    public const int IDLE_TIMEOUT = 90;

    /** Seconds a single request to a platform may take. */
    public const int MAX_DURATION = 180;

    public function create(AiProvider $provider, #[\SensitiveParameter] string $apiKey): PlatformInterface;
}
