<?php

declare(strict_types=1);

namespace App\Enum;

enum UserRole: string
{
    case User = 'user';
    case Admin = 'admin';

    /**
     * @param list<string> $roles
     */
    public static function fromRoles(array $roles): self
    {
        return in_array('ROLE_ADMIN', $roles, true) ? self::Admin : self::User;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        return match ($this) {
            self::Admin => ['ROLE_ADMIN'],
            self::User => [],
        };
    }
}
