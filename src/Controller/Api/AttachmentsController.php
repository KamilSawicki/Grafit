<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Note;
use App\Entity\User;
use App\Service\AttachmentStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_USER')]
final class AttachmentsController extends AbstractController
{
    #[Route('/api/note/{id}/attachments', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function upload(
        Note $note,
        #[CurrentUser] User $user,
        AttachmentStore $store,
        #[MapUploadedFile([
            new Assert\NotNull(),
            new Assert\Image(maxSize: AttachmentStore::MAX_SIZE, mimeTypes: AttachmentStore::MIME_TYPES),
        ])]
        UploadedFile $file,
    ): JsonResponse {
        if ($note->user->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }

        $attachment = $store->store($note, $file);

        return $this->json([
            'id' => (string) $attachment->id,
            'url' => $this->generateUrl('attachment', ['id' => $attachment->id]),
            'filename' => $attachment->filename,
        ], 201);
    }
}
