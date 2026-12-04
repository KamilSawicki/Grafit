<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\UserListItem;
use App\Dto\Api\UserPayload;
use App\Entity\User;
use App\Enum\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/user')]
#[IsGranted('ROLE_ADMIN')]
class UsersController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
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
        $user = new User();
        $this->apply($user, $payload);

        $this->em->persist($user);
        $this->em->flush();

        return $this->json($this->toListItem($user), 201);
    }

    #[Route('/{id}/edit', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function edit(User $user, #[MapRequestPayload] UserPayload $payload, #[CurrentUser] User $admin): JsonResponse
    {
        if ($user === $admin && $payload->role !== UserRole::Admin) {
            throw new BadRequestHttpException('An administrator cannot revoke their own administrator role.');
        }

        $this->apply($user, $payload);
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

    private function apply(User $user, UserPayload $payload): void
    {
        $user
            ->setName(trim($payload->name))
            ->setLogin(trim($payload->login))
            ->setRoles($payload->role->roles());

        if ($payload->password !== null && $payload->password !== '') {
            $user->setPassword($this->passwordHasher->hashPassword($user, $payload->password));
        }

        $violations = $this->validator->validate($user);
        if (count($violations) > 0) {
            throw new UnprocessableEntityHttpException('', new ValidationFailedException($user, $violations));
        }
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
