<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Api\UserPayload;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class UserAccounts
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
        private readonly EntityManagerInterface $em,
        private readonly WelcomeNote $welcomeNote,
    ) {}

    public function create(UserPayload $payload): User
    {
        $user = new User();
        $this->apply($user, $payload);

        $this->em->persist($user);
        $this->welcomeNote->createFor($user);
        $this->em->flush();

        return $user;
    }

    public function apply(User $user, UserPayload $payload): void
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
}
