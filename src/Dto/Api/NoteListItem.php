<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\AiAccess;
use App\Enum\NoteType;

readonly class NoteListItem
{
    public function __construct(
        public string $id,
        public int $number,
        public NoteType $type,
        public string $title,
        public ?string $parentId,
        public AiAccess $aiAccess,
        public int $version,
    ) {}
}
