<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class SetupState
{
    /**
     * @param list<array{code: string, name: string}> $languages
     */
    public function __construct(
        public string $language,
        public array $languages,
        public string $domain,
    ) {}
}
