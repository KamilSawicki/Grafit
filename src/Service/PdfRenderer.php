<?php

declare(strict_types=1);

namespace App\Service;

interface PdfRenderer
{
    /**
     * Renders the page at the URL once it sets document.body.dataset.ready.
     *
     * @return string PDF content
     */
    public function render(string $url): string;
}
