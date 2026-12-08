<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\AiAccess;

readonly class EditNotePayload
{
    /**
     * @param ?int $version the note version the edit is based on; null saves without checking
     */
    public function __construct(
        public string $content,
        public string $title,
        public string $css = '',
        public AiAccess $aiAccess = AiAccess::Full,
        public ?int $version = null,
    ) {}
}
