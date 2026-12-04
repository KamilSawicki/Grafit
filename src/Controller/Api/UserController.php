<?php

namespace App\Controller\Api;

use App\Dto\Api\ChangePasswordPayload;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class UserController extends AbstractController {
    #[Route('/api/me', methods: ['GET'])]
    public function me(
        #[CurrentUser] User $user
    ): JsonResponse {
        return $this->json([
            'id' => (string) $user->getId(),
            'login' => $user->getLogin(),
            'name' => $user->getName(),
            'isAdmin' => in_array('ROLE_ADMIN', $user->getRoles()),
        ]);
    }

    #[Route('/api/me/password', methods: ['PUT'])]
    public function changePassword(
        #[CurrentUser] User $user,
        #[MapRequestPayload] ChangePasswordPayload $payload,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
    ): JsonResponse {
        $user->setPassword($passwordHasher->hashPassword($user, $payload->newPassword));
        $em->flush();

        return $this->json(null, 204);
    }
}
