<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\UserRole;
use Symfony\Component\Validator\Constraints as Assert;

readonly class UserPayload
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        public string $name,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 180)]
        public string $login,
        public UserRole $role = UserRole::User,
        #[Assert\NotBlank(groups: ['create'])]
        public ?string $password = null,
    ) {}
}
