<?php

declare(strict_types=1);

namespace App\Entity\Utils;

use App\Entity\User;
use Doctrine\ORM\Mapping\ManyToOne;

trait UserFk
{
    #[ManyToOne(User::class)]
    public User $user;
}
