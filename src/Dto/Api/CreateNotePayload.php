<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\AiAccess;

class CreateNotePayload
{
    public function __construct(
        public string $content,
        public string $title,
        public ?string $parentId = null,
        public string $css = '',
        public AiAccess $aiAccess = AiAccess::Full,
    ) {}
}
