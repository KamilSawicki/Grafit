<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class OAuthClientListItem
{
    /**
     * @param list<string> $redirectUris
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $redirectUris,
        public \DateTimeImmutable $createdAt,
    ) {}
}
