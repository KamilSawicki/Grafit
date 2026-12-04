<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\UserListItem;
use App\Dto\Api\UserPayload;
use App\Entity\User;
use App\Enum\UserRole;
use App\Service\UserAccounts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/user')]
#[IsGranted('ROLE_ADMIN')]
class UsersController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserAccounts $accounts,
    ) {}

    #[Route('', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $users = $this->em->getRepository(User::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC']);

        return $this->json(array_map($this->toListItem(...), $users));
    }

    #[Route('/create', methods: ['POST'])]
    public function create(#[MapRequestPayload(validationGroups: ['Default', 'create'])] UserPayload $payload): JsonResponse
    {
        return $this->json($this->toListItem($this->accounts->create($payload)), 201);
    }

    #[Route('/{id}/edit', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function edit(User $user, #[MapRequestPayload] UserPayload $payload, #[CurrentUser] User $admin): JsonResponse
    {
        if ($user === $admin && $payload->role !== UserRole::Admin) {
            throw new BadRequestHttpException('An administrator cannot revoke their own administrator role.');
        }

        $this->accounts->apply($user, $payload);
        $this->em->flush();

        return $this->json($this->toListItem($user));
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(User $user, #[CurrentUser] User $admin): JsonResponse
    {
        if ($user === $admin) {
            throw new BadRequestHttpException('An administrator cannot delete their own account.');
        }

        $this->em->remove($user);
        $this->em->flush();

        return $this->json(null, 204);
    }

    private function toListItem(User $user): UserListItem
    {
        return new UserListItem(
            (string) $user->getId(),
            (string) $user->getName(),
            (string) $user->getLogin(),
            UserRole::fromRoles($user->getRoles()),
            $user->getLastLoginAt(),
        );
    }
}
