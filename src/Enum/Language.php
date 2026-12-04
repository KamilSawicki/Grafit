<?php

declare(strict_types=1);

namespace App\Enum;

enum Language: string
{
    case English = 'en';
    case Polish = 'pl';

    public function nativeName(): string
    {
        return match ($this) {
            self::English => 'English',
            self::Polish => 'Polski',
        };
    }
}
