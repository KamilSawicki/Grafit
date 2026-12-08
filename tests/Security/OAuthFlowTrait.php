<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Dto\Api\OAuthClientPayload;
use App\Entity\User;
use App\Service\OAuthClients;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

trait OAuthFlowTrait
{
    private const string REDIRECT_URI = 'http://127.0.0.1:33418/callback';
    private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUhU8xDSAJ7KbNh1SDSmY6qG3oZ5fG8w';

    private KernelBrowser $browser;

    /**
     * @return array{string, string} client ID and secret
     */
    private function registerClient(User $owner, string $name = 'Claude'): array
    {
        $owner = static::getContainer()->get(EntityManagerInterface::class)->find(User::class, $owner->getId());
        [$client, $secret] = static::getContainer()->get(OAuthClients::class)->create($owner, new OAuthClientPayload($name, [self::REDIRECT_URI]));

        return [$client->getIdentifier(), $secret];
    }

    /**
     * @return array<string, mixed> the token response
     */
    private function obtainTokens(User $user, string $client, string $secret): array
    {
        $this->browser->loginUser($user);

        return $this->token([
            'grant_type' => 'authorization_code',
            'client_id' => $client,
            'client_secret' => $secret,
            'redirect_uri' => self::REDIRECT_URI,
            'code' => $this->authorize($client),
            'code_verifier' => self::VERIFIER,
        ]);
    }

    private function authorize(string $client): string
    {
        $this->browser->request('GET', $this->authorizeUrl($client));
        self::assertResponseIsSuccessful();
        $this->browser->submitForm('Allow');
        self::assertResponseStatusCodeSame(302);
        self::assertStringStartsWith(self::REDIRECT_URI.'?', (string) $this->browser->getResponse()->headers->get('Location'));

        $query = $this->redirectQuery();
        self::assertSame('xyz', $query['state']);

        return $query['code'];
    }

    /**
     * @param array<string, string|null> $override
     */
    private function authorizeUrl(string $client, array $override = []): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');

        return '/authorize?'.http_build_query(array_filter([
            'response_type' => 'code',
            'client_id' => $client,
            'redirect_uri' => self::REDIRECT_URI,
            'scope' => 'mcp',
            'state' => 'xyz',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            ...$override,
        ], static fn (?string $value) => $value !== null));
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, mixed>
     */
    private function token(array $parameters): array
    {
        $this->browser->request('POST', '/token', $parameters);

        return json_decode((string) $this->browser->getResponse()->getContent(), true) ?? [];
    }

    /**
     * @return array<string, string>
     */
    private function redirectQuery(): array
    {
        parse_str((string) parse_url((string) $this->browser->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $query);

        return $query;
    }

    private function createUser(string $login, string $password = 'unused'): User
    {
        $user = (new User())->setLogin($login)->setName("Name of $login")->setRoles([]);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
