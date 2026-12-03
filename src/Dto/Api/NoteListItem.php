<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class NoteListItem
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $parentId,
        public string $aiAccess,
    ) {}
}
