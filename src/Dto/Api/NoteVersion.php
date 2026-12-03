<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class NoteVersion
{
    public function __construct(
        public string $id,
        public \DateTimeImmutable $createdAt,
        public string $authorName,
        public string $content,
        public string $css,
    ) {}
}
