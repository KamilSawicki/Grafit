<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class RelatedNotePayload
{
    public function __construct(
        public string $noteId,
    ) {}
}
