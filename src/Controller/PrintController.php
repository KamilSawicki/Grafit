<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Note;
use App\Service\NotePrintData;
use App\Translation\FrontendTranslations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final class PrintController extends AbstractController
{
    #[Route('/print/note/{id}', name: 'print_note', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsSignatureValid]
    public function note(
        Note $note,
        Request $request,
        NotePrintData $printData,
        FrontendTranslations $translations,
        UriSigner $uriSigner,
        #[Autowire(env: 'PDF_RENDER_ASSET_ORIGINS')]
        string $assetOrigins,
        #[MapQueryParameter] bool $anonymous = false,
    ): Response {
        $data = $printData->for($note, $anonymous);
        $attachments = [];

        foreach ($data['attachmentIds'] as $id) {
            $url = $request->getSchemeAndHttpHost().$this->generateUrl('print_attachment', ['id' => $id]);
            $attachments[$this->generateUrl('attachment', ['id' => $id])] = $uriSigner->sign($url, new \DateInterval('PT1M'));
        }

        $response = $this->render('print.html.twig', [
            'note' => $data,
            'attachments' => $attachments,
            'translations' => $translations->forLocale($request->getLocale()),
        ]);
        $sources = trim("'self' ".$assetOrigins);
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'none'",
            "script-src $sources 'unsafe-inline'",
            "style-src $sources 'unsafe-inline'",
            "font-src $sources data:",
            "img-src 'self' data:",
        ]));

        return $response;
    }
}
