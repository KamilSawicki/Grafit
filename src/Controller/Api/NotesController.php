<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\CreateNotePayload;
use App\Dto\Api\NoteListItem;
use App\Entity\Note;
use App\Entity\NoteRevision;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/note')]
#[IsGranted('ROLE_USER')]
class NotesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em
    ) {}

    #[Route('', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $notes = $this->em->getRepository(Note::class)->findBy(['user' => $this->getUser()], ['id' => 'ASC']);

        return $this->json(array_map(
            fn (Note $note) => new NoteListItem(
                (string) $note->id,
                $note->title,
                $note->parent ? (string) $note->parent->id : null,
                $note->aiAccess,
            ),
            $notes,
        ));
    }

    #[Route('/create', methods: ['POST'])]
    public function create(#[MapRequestPayload] CreateNotePayload $payload): JsonResponse
    {
        $note = new Note();
        $note->title = $payload->title;
        $note->content = $payload->content;
        $note->hash = md5($payload->content);

        if ($payload->parentId !== null) {
            $parent = ctype_digit($payload->parentId) ? $this->em->find(Note::class, $payload->parentId) : null;
            $note->parent = $parent ?? throw $this->createNotFoundException();
        }

        $this->em->persist($note);
        $this->addRevision($note);
        $this->em->flush();

        return $this->json(['note' => $note->id], 201);
    }

    #[Route('/{id}/edit', methods: ['PUT'])]
    public function edit(Note $note, #[MapRequestPayload] CreateNotePayload $payload): JsonResponse
    {
        $hash = md5($payload->content);

        if ($hash !== $note->hash) {
            $note->title = $payload->title;
            $note->content = $payload->content;
            $note->hash = $hash;

            $this->addRevision($note);
            $this->em->flush();
        }

        return $this->json(['note' => $note->id]);
    }

    private function addRevision(Note $note): void
    {
        $revision = new NoteRevision();
        $revision->note = $note;
        $revision->content = $note->content;

        $this->em->persist($revision);
    }
}
