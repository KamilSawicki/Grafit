<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\CssPayload;
use App\Entity\SystemConfig;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/system-css')]
#[IsGranted('ROLE_USER')]
class SystemCssController extends AbstractController
{
    private const KEY = 'system_css';

    public function __construct(
        private readonly EntityManagerInterface $em
    ) {}

    #[Route('', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return $this->json(new CssPayload($this->em->find(SystemConfig::class, self::KEY)?->value ?? ''));
    }

    #[Route('', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(#[MapRequestPayload] CssPayload $payload): JsonResponse
    {
        $config = $this->em->find(SystemConfig::class, self::KEY);

        if ($config === null) {
            $config = new SystemConfig();
            $config->key = self::KEY;
            $this->em->persist($config);
        }

        $config->value = $payload->css;
        $this->em->flush();

        return $this->json($payload);
    }
}
