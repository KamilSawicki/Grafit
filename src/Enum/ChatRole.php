<?php

declare(strict_types=1);

namespace App\Enum;

enum ChatRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
}
