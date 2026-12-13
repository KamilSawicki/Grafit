<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\AiKeyPayload;
use App\Entity\AiKey;
use App\Entity\User;
use App\Enum\AiProvider;
use App\Service\AiKeys;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/ai-keys')]
#[IsGranted('ROLE_USER')]
final class AiKeysController extends AbstractController
{
    public function __construct(
        private readonly AiKeys $aiKeys,
    ) {}

    #[Route('', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'own' => $this->present($this->aiKeys->find($user), true),
            'system' => $this->present($this->aiKeys->find(null), $this->isGranted('ROLE_ADMIN')),
            'providers' => array_map(static fn (AiProvider $provider) => [
                'id' => $provider->value,
                'label' => $provider->label(),
                'defaultModel' => $provider->defaultModel(),
                'models' => $provider->models(),
            ], AiProvider::cases()),
        ]);
    }

    #[Route('/own', methods: ['PUT'])]
    public function saveOwn(#[CurrentUser] User $user, #[MapRequestPayload] AiKeyPayload $payload): JsonResponse
    {
        return $this->json($this->present($this->save($user, $payload), true));
    }

    #[Route('/own', methods: ['DELETE'])]
    public function removeOwn(#[CurrentUser] User $user): JsonResponse
    {
        $this->aiKeys->remove($user);

        return $this->json(null, 204);
    }

    #[Route('/system', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function saveSystem(#[MapRequestPayload] AiKeyPayload $payload): JsonResponse
    {
        return $this->json($this->present($this->save(null, $payload), true));
    }

    #[Route('/system', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function removeSystem(): JsonResponse
    {
        $this->aiKeys->remove(null);

        return $this->json(null, 204);
    }

    private function save(?User $owner, AiKeyPayload $payload): AiKey
    {
        try {
            return $this->aiKeys->save($owner, $payload->provider, $payload->model, $payload->apiKey);
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException('ai_key.api_key.required', $exception);
        }
    }

    /**
     * @return ?array{provider: string, model: string, hint: ?string}
     */
    private function present(?AiKey $key, bool $withHint): ?array
    {
        return $key === null ? null : [
            'provider' => $key->provider->value,
            'model' => $key->model,
            'hint' => $withHint ? $key->hint : null,
        ];
    }
}
