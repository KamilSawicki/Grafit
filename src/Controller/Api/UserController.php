<?php

namespace App\Controller\Api;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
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
}
