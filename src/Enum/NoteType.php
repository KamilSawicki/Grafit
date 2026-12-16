<?php

declare(strict_types=1);

namespace App\Enum;

enum NoteType: string
{
    case Note = 'note';
    case Todo = 'todo';

    public function keyPrefix(): string
    {
        return match ($this) {
            self::Note => 'N-',
            self::Todo => 'T-',
        };
    }
}
