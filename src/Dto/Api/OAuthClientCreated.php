<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class OAuthClientCreated
{
    public function __construct(
        public OAuthClientListItem $client,
        public string $secret,
    ) {}
}
