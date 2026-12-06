<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\User;
use App\Service\AttachmentStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AttachmentController extends AbstractController
{
    #[Route('/attachments/{id}', name: 'attachment', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Attachment $attachment, #[CurrentUser] User $user, Request $request, AttachmentStore $store): Response
    {
        if ($attachment->user->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }

        return $store->response($attachment, $request);
    }

    #[Route('/print/attachments/{id}', name: 'print_attachment', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsSignatureValid]
    public function print(Attachment $attachment, Request $request, AttachmentStore $store): Response
    {
        return $store->response($attachment, $request);
    }
}
