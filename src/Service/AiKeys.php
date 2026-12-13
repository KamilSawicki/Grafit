<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AiKey;
use App\Entity\User;
use App\Enum\AiProvider;
use Doctrine\ORM\EntityManagerInterface;

final class AiKeys
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SecretBox $secretBox,
    ) {}

    /**
     * The key the user's conversations use: their own one, otherwise the system one.
     */
    public function forUser(User $user): ?AiKey
    {
        return $this->find($user) ?? $this->find(null);
    }

    public function find(?User $owner): ?AiKey
    {
        return $this->em->getRepository(AiKey::class)->findOneBy(['user' => $owner]);
    }

    /**
     * @param ?User   $owner  null for the system key
     * @param ?string $apiKey null keeps the stored key, which is possible only for the same provider
     */
    public function save(?User $owner, AiProvider $provider, string $model, #[\SensitiveParameter] ?string $apiKey): AiKey
    {
        $key = $this->find($owner);

        if ($apiKey === null && ($key === null || $key->provider !== $provider)) {
            throw new \InvalidArgumentException('An API key is required for a new provider.');
        }

        if ($key === null) {
            $key = new AiKey();
            $key->user = $owner;
            $this->em->persist($key);
        }

        $key->provider = $provider;
        $key->model = $model;

        if ($apiKey !== null) {
            $key->secret = $this->secretBox->seal($apiKey);
            $key->hint = mb_substr($apiKey, -4);
        }

        $this->em->flush();

        return $key;
    }

    public function remove(?User $owner): void
    {
        $key = $this->find($owner);

        if ($key !== null) {
            $this->em->remove($key);
            $this->em->flush();
        }
    }

    public function apiKey(AiKey $key): string
    {
        return $this->secretBox->open($key->secret);
    }
}
