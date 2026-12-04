<?php

declare(strict_types=1);

namespace App\Dto\Api;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

readonly class ChangePasswordPayload
{
    public function __construct(
        #[UserPassword]
        public string $currentPassword,
        #[Assert\NotBlank]
        public string $newPassword,
    ) {}
}
