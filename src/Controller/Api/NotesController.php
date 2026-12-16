<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\AutosaveNotePayload;
use App\Dto\Api\CreateNotePayload;
use App\Dto\Api\EditNotePayload;
use App\Dto\Api\MoveNotePayload;
use App\Dto\Api\NoteDetails;
use App\Dto\Api\NoteListItem;
use App\Dto\Api\NoteVersion;
use App\Dto\Api\RelatedNotePayload;
use App\Dto\Api\RenameNotePayload;
use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\OAuthClient;
use App\Entity\User;
use App\Service\AuditAuthor;
use App\Service\NotePdfExporter;
use App\Service\NoteRevisions;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/api/note')]
#[IsGranted('ROLE_USER')]
class NotesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
        private readonly NoteRevisions $revisions,
    ) {}

    #[Route('', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $notes = $this->em->getRepository(Note::class)->findBy(['user' => $this->getUser()], ['id' => 'ASC']);

        $response = $this->json(array_map(
            fn (Note $note) => new NoteListItem(
                (string) $note->id,
                $note->number,
                $note->type,
                $note->title,
                $note->parent ? (string) $note->parent->id : null,
                $note->aiAccess,
                $note->version,
            ),
            $notes,
        ));
        $response->setEtag(md5((string) $response->getContent()));
        $response->headers->addCacheControlDirective('no-cache');
        $response->setPrivate();
        $response->isNotModified($request);

        return $response;
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Note $note): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $revisions = $this->em->getRepository(NoteRevision::class)->findBy(['note' => $note], ['id' => 'DESC']);
        $names = $this->authorNames($note, [...array_column($revisions, 'createdBy'), $note->updatedBy]);

        return $this->json(new NoteDetails(
            (string) $note->id,
            $note->title,
            $note->type,
            $note->aiAccess,
            $note->version,
            $note->updatedAt,
            $note->updatedBy === null ? null : (string) ($names[$note->updatedBy] ?? $note->updatedBy),
            $note->content,
            $note->css,
            $note->lastTask(),
            $note->autosave,
            array_map(
                fn (NoteRevision $revision) => new NoteVersion(
                    (string) $revision->id,
                    $revision->updatedAt,
                    (string) ($names[$revision->createdBy] ?? $revision->createdBy),
                    $revision->content,
                    $revision->css,
                ),
                $revisions,
            ),
            array_values($note->related->map(fn (Note $related) => (string) $related->id)->toArray()),
        ));
    }

    #[Route('/create', methods: ['POST'])]
    public function create(#[MapRequestPayload] CreateNotePayload $payload): JsonResponse
    {
        $note = new Note();
        $note->title = $payload->title;
        $note->content = $payload->content;
        $note->css = $payload->css;
        $note->aiAccess = $payload->aiAccess;
        $note->type = $payload->type;
        $note->hash = $note->contentHash();
        $note->parent = $this->findParent($payload->parentId);
        $note->trackTasks();

        $this->em->persist($note);
        $this->revisions->record($note);
        $this->em->flush();

        return $this->json(['note' => $note->id, 'number' => $note->number, 'type' => $note->type, 'version' => $note->version], 201);
    }

    #[Route('/{id}/edit', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function edit(Note $note, #[MapRequestPayload] EditNotePayload $payload): JsonResponse
    {
        $this->denyUnlessOwner($note);
        $this->lockVersion($note, $payload->version);

        $note->title = $payload->title;
        $note->content = $payload->content;
        $note->css = $payload->css;
        $note->aiAccess = $payload->aiAccess;
        $note->autosave = false;
        $note->trackTasks($payload->lastTask);
        $hash = $note->contentHash();

        if ($hash !== $note->hash) {
            $note->hash = $hash;
            $this->revisions->record($note);
        }

        $this->em->flush();

        return $this->json(['note' => $note->id, 'version' => $note->version]);
    }

    #[Route('/{id}/autosave', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function autosave(Note $note, #[MapRequestPayload] AutosaveNotePayload $payload): JsonResponse
    {
        $this->denyUnlessOwner($note);
        $this->lockVersion($note, $payload->version);

        $note->content = $payload->content;
        $note->autosave = true;
        $note->trackTasks($payload->lastTask);
        $this->em->flush();

        return $this->json(['note' => $note->id, 'version' => $note->version]);
    }

    #[Route('/{id}/title', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function rename(Note $note, #[MapRequestPayload] RenameNotePayload $payload): JsonResponse
    {
        $this->denyUnlessOwner($note);
        $this->lockVersion($note, $payload->version);

        $note->title = $payload->title;
        $this->em->flush();

        return $this->json(['note' => $note->id, 'version' => $note->version]);
    }

    #[Route('/{id}/move', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function move(Note $note, #[MapRequestPayload] MoveNotePayload $payload): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $parent = $this->findParent($payload->parentId);
        for ($ancestor = $parent; $ancestor !== null; $ancestor = $ancestor->parent) {
            if ($ancestor === $note) {
                throw new BadRequestHttpException('A note cannot be moved into itself or its descendant.');
            }
        }

        $note->parent = $parent;
        $this->em->flush();

        return $this->json(['note' => $note->id]);
    }

    #[Route('/{id}/export', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function export(
        Note $note,
        NotePdfExporter $exporter,
        SluggerInterface $slugger,
        #[MapQueryParameter] bool $anonymous = false,
    ): BinaryFileResponse {
        $this->denyUnlessOwner($note);

        $filename = $slugger->slug($note->title)->lower()->toString() ?: 'note';

        $response = $this->file($exporter->export($note, $anonymous), $filename.'.pdf', ResponseHeaderBag::DISPOSITION_ATTACHMENT);
        $response->headers->set('Content-Type', 'application/pdf');

        return $response->deleteFileAfterSend();
    }

    #[Route('/{id}/related', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addRelated(Note $note, #[MapRequestPayload] RelatedNotePayload $payload): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $related = $this->findOwnNote($payload->noteId);
        if ($related === $note) {
            throw new BadRequestHttpException('A note cannot be related to itself.');
        }

        if (!$note->related->contains($related)) {
            $note->related->add($related);
            $related->related->add($note);
            $this->em->flush();
        }

        return $this->json(null, 204);
    }

    #[Route('/{id}/related/{relatedId}', requirements: ['id' => '\d+', 'relatedId' => '\d+'], methods: ['DELETE'])]
    public function removeRelated(Note $note, string $relatedId): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $related = $this->findOwnNote($relatedId);
        $note->related->removeElement($related);
        $related->related->removeElement($note);
        $this->em->flush();

        return $this->json(null, 204);
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(Note $note): JsonResponse
    {
        $this->denyUnlessOwner($note);

        $this->em->remove($note);
        $this->em->flush();

        return $this->json(null, 204);
    }

    private function findParent(?string $id): ?Note
    {
        if ($id === null) {
            return null;
        }

        return $this->findOwnNote($id);
    }

    private function findOwnNote(string $id): Note
    {
        $note = ctype_digit($id) ? $this->em->find(Note::class, $id) : null;
        if ($note === null) {
            throw $this->createNotFoundException();
        }

        $this->denyUnlessOwner($note);

        return $note;
    }

    private function denyUnlessOwner(Note $note): void
    {
        if ($note->user !== $this->getUser()) {
            throw $this->createNotFoundException();
        }
    }

    private function lockVersion(Note $note, ?int $version): void
    {
        if ($version !== null) {
            $this->em->lock($note, LockMode::OPTIMISTIC, $version);
        }
    }

    /**
     * @param list<?string> $identifiers logins of users or identifiers of the owner's OAuth clients
     *
     * @return array<string, string> display names keyed by identifier
     */
    private function authorNames(Note $note, array $identifiers): array
    {
        $identifiers = array_values(array_unique(array_filter($identifiers, static fn (?string $identifier) => $identifier !== null)));
        $names = [];
        foreach ($this->em->getRepository(User::class)->findBy(['login' => $identifiers]) as $user) {
            $names[$user->getLogin()] = $user->getName();
        }
        foreach ($this->em->getRepository(OAuthClient::class)->findBy(['identifier' => $identifiers, 'user' => $note->user]) as $client) {
            $names[$client->getIdentifier()] ??= $client->getName();
        }
        foreach ($identifiers as $identifier) {
            if (str_starts_with($identifier, AuditAuthor::ASSISTANT_PREFIX)) {
                $model = substr($identifier, \strlen(AuditAuthor::ASSISTANT_PREFIX));
                $names[$identifier] = $this->translator->trans('chat.author', ['model' => $model]);
            }
        }

        return $names;
    }

}
