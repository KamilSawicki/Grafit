<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\ShareMode;
use Symfony\Component\Validator\Constraints as Assert;

readonly class CreateSharePayload
{
    public function __construct(
        public ShareMode $mode = ShareMode::Full,
        #[Assert\Choice(choices: [1, 7, 30])]
        public ?int $expiresInDays = 7,
        public bool $pinVersion = false,
        public bool $censored = true,
    ) {}
}
