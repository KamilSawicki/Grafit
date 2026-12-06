<?php

declare(strict_types=1);

namespace App\Service;

use App\Translation\FrontendTranslations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

class NotePage
{
    public function __construct(
        private readonly Environment $twig,
        private readonly FrontendTranslations $translations,
        #[Autowire(env: 'PDF_RENDER_ASSET_ORIGINS')]
        private readonly string $assetOrigins,
    ) {}

    /**
     * @param array<string, mixed>       $note        data from NotePrintData
     * @param array<string, string>      $attachments attachment URL in the content => URL the page loads it from
     * @param array{pdf: string, md: string}|null $share links shown on the share page
     */
    public function render(Request $request, array $note, array $attachments, ?array $share = null): Response
    {
        $response = new Response($this->twig->render('print.html.twig', [
            'note' => $note,
            'attachments' => $attachments,
            'share' => $share,
            'translations' => $this->translations->forLocale($request->getLocale()),
        ]));

        $sources = trim("'self' ".$this->assetOrigins);
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'none'",
            "script-src $sources 'unsafe-inline'",
            "style-src $sources 'unsafe-inline'",
            "font-src $sources data:",
            "img-src 'self' data:",
            "base-uri 'none'",
            "form-action 'none'",
            "frame-ancestors 'none'",
        ]));

        return $response;
    }
}
