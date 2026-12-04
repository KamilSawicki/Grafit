<?php

declare(strict_types=1);

namespace App\Dto\Api;

readonly class SetupDomainResult
{
    public function __construct(
        public bool $verified,
    ) {}
}
