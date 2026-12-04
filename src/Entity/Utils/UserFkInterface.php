<?php

declare(strict_types=1);

namespace App\Entity\Utils;

use App\Entity\User;

interface UserFkInterface
{
    public User $user { get; set; }
}
