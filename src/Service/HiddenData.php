<?php

declare(strict_types=1);

namespace App\Service;

final class HiddenData
{
    public const string PATTERN = '/#\[hidden\]\(([^)]*)\)\(([^)]*)\)/';

    public static function censor(string $content): string
    {
        return (string) preg_replace(self::PATTERN, '#[hidden]()($2)', $content);
    }
}
