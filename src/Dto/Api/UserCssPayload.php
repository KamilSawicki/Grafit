<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class UserCssPayload
{
    public function __construct(
        public string $css,
    ) {}
}
