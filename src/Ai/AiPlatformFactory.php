<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enum\AiProvider;
use Symfony\AI\Platform\PlatformInterface;

interface AiPlatformFactory
{
    public function create(AiProvider $provider, #[\SensitiveParameter] string $apiKey): PlatformInterface;
}
