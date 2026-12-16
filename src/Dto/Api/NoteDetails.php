<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\AiAccess;
use App\Enum\NoteType;

readonly class NoteDetails
{
    /**
     * @param list<NoteVersion> $versions
     * @param list<string> $relatedIds
     */
    public function __construct(
        public string $id,
        public string $title,
        public NoteType $type,
        public AiAccess $aiAccess,
        public int $version,
        public \DateTimeImmutable $updatedAt,
        public ?string $updatedBy,
        public string $content,
        public string $css,
        public int $lastTask,
        public bool $autosave,
        public array $versions,
        public array $relatedIds,
    ) {}
}
