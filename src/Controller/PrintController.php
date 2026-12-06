<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Service\NotePage;
use App\Service\NotePrintData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
        NotePage $page,
        UriSigner $uriSigner,
        EntityManagerInterface $em,
        #[MapQueryParameter] bool $anonymous = false,
        #[MapQueryParameter] ?bool $censored = null,
        #[MapQueryParameter] ?int $revision = null,
    ): Response {
        $pinned = null;

        if ($revision !== null) {
            $pinned = $em->getRepository(NoteRevision::class)->findOneBy(['id' => $revision, 'note' => $note])
                ?? throw $this->createNotFoundException();
        }

        $data = $printData->for($note, $anonymous, $censored, $pinned);
        $attachments = [];

        foreach ($data['attachmentIds'] as $id) {
            $url = $request->getSchemeAndHttpHost().$this->generateUrl('print_attachment', ['id' => $id]);
            $attachments[$this->generateUrl('attachment', ['id' => $id])] = $uriSigner->sign($url, new \DateInterval('PT1M'));
        }

        return $page->render($request, $data, $attachments);
    }
}
