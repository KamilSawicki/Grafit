<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\Language;

readonly class SetupLanguagePayload
{
    public function __construct(
        public Language $language,
    ) {}
}
