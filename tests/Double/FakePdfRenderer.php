<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Service\PdfRenderer;

final class FakePdfRenderer implements PdfRenderer
{
    public function render(string $url): string
    {
        return '%PDF-fake '.$url;
    }
}
