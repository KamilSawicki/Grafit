<?php

declare(strict_types=1);

namespace App\Enum;

enum SystemConfigKey: string
{
    case Domain = 'domain';
    case Locale = 'locale';
    case SystemCss = 'system_css';
}
