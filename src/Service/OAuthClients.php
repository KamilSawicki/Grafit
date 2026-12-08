<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Api\OAuthClientPayload;
use App\Entity\OAuthClient;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use League\Bundle\OAuth2ServerBundle\OAuth2Grants;
use League\Bundle\OAuth2ServerBundle\Service\CredentialsRevokerInterface;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\RedirectUri;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

class OAuthClients
{
    public const string SCOPE = 'mcp';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CredentialsRevokerInterface $revoker,
        #[Autowire(service: 'league.oauth2_server.password_hasher')]
        private readonly PasswordHasherInterface $secretHasher,
    ) {}

    /**
     * @return list<OAuthClient>
     */
    public function ownedBy(User $user): array
    {
        return $this->em->getRepository(OAuthClient::class)->findBy(['user' => $user], ['createdAt' => 'ASC']);
    }

    public function findOwned(string $identifier, User $user): ?OAuthClient
    {
        return $this->em->getRepository(OAuthClient::class)->findOneBy(['identifier' => $identifier, 'user' => $user]);
    }

    /**
     * @return array{OAuthClient, string} the client and its plain secret, which is stored only as a hash
     */
    public function create(User $user, OAuthClientPayload $payload): array
    {
        $secret = bin2hex(random_bytes(24));

        $client = new OAuthClient(trim($payload->name), bin2hex(random_bytes(16)), $this->secretHasher->hash($secret));
        $client->user = $user;
        $client->createdAt = new \DateTimeImmutable();
        $client->setGrants(new Grant(OAuth2Grants::AUTHORIZATION_CODE), new Grant(OAuth2Grants::REFRESH_TOKEN));
        $client->setScopes(new Scope(self::SCOPE));
        $this->apply($client, $payload);

        $this->em->persist($client);
        $this->em->flush();

        return [$client, $secret];
    }

    public function update(OAuthClient $client, OAuthClientPayload $payload): void
    {
        $this->apply($client, $payload);
        $this->em->flush();
    }

    public function revokeAccess(OAuthClient $client): void
    {
        $this->revoker->revokeCredentialsForClient($client);
    }

    public function remove(OAuthClient $client): void
    {
        $this->em->remove($client);
        $this->em->flush();
    }

    private function apply(OAuthClient $client, OAuthClientPayload $payload): void
    {
        $client->setName(trim($payload->name));
        $client->setRedirectUris(...array_map(
            static fn (string $uri) => new RedirectUri($uri),
            array_values(array_unique($payload->redirectUris)),
        ));
    }
}
