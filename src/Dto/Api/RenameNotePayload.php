<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class RenameNotePayload
{
    public function __construct(
        public string $title,
        public ?int $version = null,
    ) {}
}
