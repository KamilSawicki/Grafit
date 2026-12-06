<?php

declare(strict_types=1);

namespace App\Enum;

enum ShareMode: string
{
    case Full = 'full';
    case Anonymous = 'anonymous';
}
