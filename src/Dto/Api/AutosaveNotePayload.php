<?php

declare(strict_types=1);

namespace App\Dto\Api;

use Symfony\Component\Validator\Constraints as Assert;

readonly class AutosaveNotePayload
{
    public function __construct(
        public string $content,
        public ?int $version = null,
        #[Assert\PositiveOrZero]
        public int $lastTask = 0,
    ) {}
}
