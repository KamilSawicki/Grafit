<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\AiAccess;
use Symfony\Component\Validator\Constraints as Assert;

readonly class EditNotePayload
{
    /**
     * @param ?int $version the note version the edit is based on; null saves without checking
     * @param int $lastTask the highest task number the editor has assigned
     */
    public function __construct(
        public string $content,
        public string $title,
        public string $css = '',
        public AiAccess $aiAccess = AiAccess::Full,
        public ?int $version = null,
        #[Assert\PositiveOrZero]
        public int $lastTask = 0,
    ) {}
}
