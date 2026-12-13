<?php

declare(strict_types=1);

namespace App\Dto\Api;

use Symfony\Component\Validator\Constraints as Assert;

readonly class ChatPayload
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim', message: 'chat.message.required')]
        #[Assert\Length(max: 20000, maxMessage: 'chat.message.too_long')]
        public string $message,
    ) {}
}
