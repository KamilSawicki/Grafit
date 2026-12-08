<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class AnonymizedContent
{
    /**
     * @param array<string, string> $hidden description of each hidden value, keyed by its placeholder
     */
    public function __construct(
        public string $content,
        public array $hidden,
    ) {}
}
