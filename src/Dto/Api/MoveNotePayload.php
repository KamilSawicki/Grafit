<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class MoveNotePayload
{
    public function __construct(
        public ?string $parentId = null,
    ) {}
}
