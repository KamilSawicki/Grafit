<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\OAuthClientCreated;
use App\Dto\Api\OAuthClientListItem;
use App\Dto\Api\OAuthClientPayload;
use App\Entity\OAuthClient;
use App\Entity\User;
use App\Service\OAuthClients;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/oauth-client')]
#[IsGranted('ROLE_USER')]
final class OAuthClientsController extends AbstractController
{
    private const string IDENTIFIER = '[0-9a-f]{32}';

    public function __construct(
        private readonly OAuthClients $clients,
    ) {}

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(array_map($this->toListItem(...), $this->clients->ownedBy($user)));
    }

    #[Route('/create', methods: ['POST'])]
    public function create(#[MapRequestPayload] OAuthClientPayload $payload, #[CurrentUser] User $user): JsonResponse
    {
        [$client, $secret] = $this->clients->create($user, $payload);

        return $this->json(new OAuthClientCreated($this->toListItem($client), $secret), 201);
    }

    #[Route('/{identifier}/edit', requirements: ['identifier' => self::IDENTIFIER], methods: ['PUT'])]
    public function edit(string $identifier, #[MapRequestPayload] OAuthClientPayload $payload, #[CurrentUser] User $user): JsonResponse
    {
        $client = $this->find($identifier, $user);
        $this->clients->update($client, $payload);

        return $this->json($this->toListItem($client));
    }

    #[Route('/{identifier}/revoke', requirements: ['identifier' => self::IDENTIFIER], methods: ['POST'])]
    public function revoke(string $identifier, #[CurrentUser] User $user): JsonResponse
    {
        $this->clients->revokeAccess($this->find($identifier, $user));

        return $this->json(null, 204);
    }

    #[Route('/{identifier}', requirements: ['identifier' => self::IDENTIFIER], methods: ['DELETE'])]
    public function delete(string $identifier, #[CurrentUser] User $user): JsonResponse
    {
        $this->clients->remove($this->find($identifier, $user));

        return $this->json(null, 204);
    }

    private function find(string $identifier, User $user): OAuthClient
    {
        return $this->clients->findOwned($identifier, $user) ?? throw $this->createNotFoundException();
    }

    private function toListItem(OAuthClient $client): OAuthClientListItem
    {
        return new OAuthClientListItem(
            $client->getIdentifier(),
            $client->getName(),
            array_map(strval(...), $client->getRedirectUris()),
            $client->createdAt,
        );
    }
}
