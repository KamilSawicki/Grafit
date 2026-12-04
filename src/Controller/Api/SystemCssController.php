<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\CssPayload;
use App\Enum\SystemConfigKey;
use App\Service\SystemConfigStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/system-css')]
#[IsGranted('ROLE_USER')]
class SystemCssController extends AbstractController
{
    public function __construct(
        private readonly SystemConfigStore $config,
    ) {}

    #[Route('', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return $this->json(new CssPayload($this->config->get(SystemConfigKey::SystemCss) ?? ''));
    }

    #[Route('', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(#[MapRequestPayload] CssPayload $payload): JsonResponse
    {
        $this->config->set(SystemConfigKey::SystemCss, $payload->css);

        return $this->json($payload);
    }
}
