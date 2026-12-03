<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\UserCssPayload;
use App\Entity\User;
use App\Entity\UserCss;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/user-css')]
#[IsGranted('ROLE_USER')]
class UserCssController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em
    ) {}

    #[Route('', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        $userCss = $this->em->getRepository(UserCss::class)->findOneBy(['user' => $user]);

        return $this->json(new UserCssPayload($userCss?->css ?? ''));
    }

    #[Route('', methods: ['PUT'])]
    public function edit(#[CurrentUser] User $user, #[MapRequestPayload] UserCssPayload $payload): JsonResponse
    {
        $userCss = $this->em->getRepository(UserCss::class)->findOneBy(['user' => $user]);

        if ($userCss === null) {
            $userCss = new UserCss();
            $userCss->user = $user;
            $this->em->persist($userCss);
        }

        $userCss->css = $payload->css;
        $this->em->flush();

        return $this->json($payload);
    }
}
