<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\CreateSharePayload;
use App\Entity\Note;
use App\Entity\Share;
use App\Security\Voter\NoteVoter;
use App\Service\NoteSharing;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/note/{id}/shares', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_USER')]
#[IsGranted(NoteVoter::OWN, subject: 'note', statusCode: 404)]
final class SharesController extends AbstractController
{
    public function __construct(
        private readonly NoteSharing $sharing,
    ) {}

    #[Route('', methods: ['GET'])]
    public function list(Note $note): JsonResponse
    {
        return $this->json(array_map($this->present(...), $this->sharing->activeFor($note)));
    }

    #[Route('', methods: ['POST'])]
    public function create(Note $note, #[MapRequestPayload] CreateSharePayload $payload): JsonResponse
    {
        $share = $this->sharing->create($note, $payload->mode, $payload->expiresInDays, $payload->pinVersion, $payload->censored);

        return $this->json($this->present($share), 201);
    }

    #[Route('/{shareId}', requirements: ['shareId' => '\d+'], methods: ['DELETE'])]
    public function revoke(Note $note, int $shareId, EntityManagerInterface $em): JsonResponse
    {
        $share = $em->getRepository(Share::class)->findOneBy(['id' => $shareId, 'note' => $note])
            ?? throw $this->createNotFoundException();

        $em->remove($share);
        $em->flush();

        return $this->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Share $share): array
    {
        $url = fn (string $format) => $this->generateUrl('share', ['token' => $share->token, '_format' => $format], UrlGeneratorInterface::ABSOLUTE_URL);

        return [
            'id' => (string) $share->id,
            'mode' => $share->mode->value,
            'pinned' => $share->revision !== null,
            'censored' => $share->censored,
            'createdAt' => $share->createdAt->format(\DATE_ATOM),
            'expiresAt' => $share->expiresAt?->format(\DATE_ATOM),
            'urls' => ['page' => $url('html'), 'pdf' => $url('pdf'), 'md' => $url('md')],
        ];
    }
}
