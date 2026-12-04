<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\UserRole;

readonly class UserListItem
{
    public function __construct(
        public string $id,
        public string $name,
        public string $login,
        public UserRole $role,
        public ?\DateTimeImmutable $lastLoginAt,
    ) {}
}
