<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class NoteDetails
{
    /**
     * @param list<NoteVersion> $versions
     * @param list<string> $relatedIds
     */
    public function __construct(
        public string $id,
        public string $content,
        public string $css,
        public bool $autosave,
        public array $versions,
        public array $relatedIds,
    ) {}
}
