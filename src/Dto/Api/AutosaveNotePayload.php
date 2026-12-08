<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class AutosaveNotePayload
{
    public function __construct(
        public string $content,
        public ?int $version = null,
    ) {}
}
