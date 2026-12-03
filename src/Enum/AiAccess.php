<?php

declare(strict_types=1);

namespace App\Enum;

enum AiAccess: string
{
    case Full = 'full';
    case Deny = 'deny';
    case Read = 'read';
}
