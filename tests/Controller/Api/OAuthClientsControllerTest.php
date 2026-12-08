<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\OAuthClient;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final class OAuthClientsControllerTest extends WebTestCase
{
    private const array LOGINS = ['oauth-clients-owner', 'oauth-clients-other'];

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        parent::tearDown();
    }

    public function testRequiresLogin(): void
    {
        $this->createUser('oauth-clients-owner');
        $this->client->jsonRequest('GET', '/api/oauth-client');

        self::assertResponseStatusCodeSame(401);
    }

    public function testCreatesClientWithHashedSecret(): void
    {
        $owner = $this->createUser('oauth-clients-owner');
        $this->client->loginUser($owner);

        $this->client->jsonRequest('POST', '/api/oauth-client/create', [
            'name' => ' Claude ',
            'redirectUris' => ['https://claude.ai/api/mcp/auth_callback', 'http://127.0.0.1/callback', 'http://127.0.0.1/callback'],
        ]);

        self::assertResponseStatusCodeSame(201);
        $response = $this->response();
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $response['client']['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $response['secret']);
        self::assertSame([
            'name' => 'Claude',
            'redirectUris' => ['https://claude.ai/api/mcp/auth_callback', 'http://127.0.0.1/callback'],
        ], array_diff_key($response['client'], ['id' => true, 'createdAt' => true]));

        $this->em->clear();
        $client = $this->em->find(OAuthClient::class, $response['client']['id']);
        self::assertSame($owner->getId(), $client->user->getId());
        self::assertTrue($client->isConfidential());
        self::assertNotSame($response['secret'], $client->getSecret());
        self::assertTrue($this->secretHasher()->verify($client->getSecret(), $response['secret']));
        self::assertSame(['authorization_code', 'refresh_token'], array_map(strval(...), $client->getGrants()));
        self::assertSame(['mcp'], array_map(strval(...), $client->getScopes()));

        $this->client->jsonRequest('GET', '/api/oauth-client');
        self::assertArrayNotHasKey('secret', $this->response()[0]);
    }

    public function testValidatesPayload(): void
    {
        $this->client->loginUser($this->createUser('oauth-clients-owner'));

        $this->client->jsonRequest('POST', '/api/oauth-client/create', ['name' => ' ', 'redirectUris' => []]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['name', 'redirectUris'], array_column($this->response()['violations'], 'propertyPath'));

        $this->client->jsonRequest('POST', '/api/oauth-client/create', ['name' => 'Bad', 'redirectUris' => [
            'https://example.com/callback',
            'http://example.com/callback',
            'javascript:alert(1)',
            'https://example.com/callback#fragment',
            'http://localhost:8000/callback',
            'not a uri',
        ]]);
        self::assertResponseStatusCodeSame(422);
        $violations = $this->response()['violations'];
        self::assertSame(['redirectUris[1]', 'redirectUris[2]', 'redirectUris[3]', 'redirectUris[5]'], array_column($violations, 'propertyPath'));
        self::assertSame('"http://example.com/callback" is not an allowed redirect URI. Use HTTPS, or HTTP on localhost, 127.0.0.1 or [::1].', $violations[0]['title']);
    }

    public function testListsOnlyOwnClients(): void
    {
        $owner = $this->createUser('oauth-clients-owner');
        $this->registerClient($this->createUser('oauth-clients-other'), 'Foreign');
        $own = $this->registerClient($owner, 'Own');

        $this->client->loginUser($owner);
        $this->client->jsonRequest('GET', '/api/oauth-client');

        self::assertResponseIsSuccessful();
        self::assertSame([$own], array_column($this->response(), 'id'));
    }

    public function testEditsOwnClient(): void
    {
        $owner = $this->createUser('oauth-clients-owner');
        $id = $this->registerClient($owner, 'Old');
        $secret = $this->em->find(OAuthClient::class, $id)->getSecret();

        $this->client->jsonRequest('PUT', "/api/oauth-client/$id/edit", ['name' => 'New', 'redirectUris' => ['https://example.com/a', 'https://example.com/b']]);

        self::assertResponseIsSuccessful();
        self::assertSame('New', $this->response()['name']);
        self::assertSame(['https://example.com/a', 'https://example.com/b'], $this->response()['redirectUris']);
        $this->em->clear();
        self::assertSame($secret, $this->em->find(OAuthClient::class, $id)->getSecret());
    }

    public function testCannotTouchForeignClient(): void
    {
        $owner = $this->createUser('oauth-clients-owner');
        $id = $this->registerClient($this->createUser('oauth-clients-other'), 'Foreign');
        $this->client->loginUser($owner);

        $this->client->jsonRequest('PUT', "/api/oauth-client/$id/edit", ['name' => 'Mine', 'redirectUris' => ['https://example.com/cb']]);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('POST', "/api/oauth-client/$id/revoke");
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('DELETE', "/api/oauth-client/$id");
        self::assertResponseStatusCodeSame(404);

        $this->em->clear();
        self::assertSame('Foreign', $this->em->find(OAuthClient::class, $id)->getName());
    }

    public function testDeletesClientAndOwnerDeletionRemovesClients(): void
    {
        $owner = $this->createUser('oauth-clients-owner');
        $first = $this->registerClient($owner, 'First');
        $second = $this->registerClient($owner, 'Second');

        $this->client->jsonRequest('DELETE', "/api/oauth-client/$first");
        self::assertResponseStatusCodeSame(204);

        $this->em->clear();
        self::assertNull($this->em->find(OAuthClient::class, $first));

        $this->em->remove($this->em->find(User::class, $owner->getId()));
        $this->em->flush();
        $this->em->clear();
        self::assertNull($this->em->find(OAuthClient::class, $second));
    }

    private function registerClient(User $owner, string $name): string
    {
        $this->client->loginUser($owner);
        $this->client->jsonRequest('POST', '/api/oauth-client/create', ['name' => $name, 'redirectUris' => ['https://example.com/cb']]);
        self::assertResponseStatusCodeSame(201);

        return $this->response()['client']['id'];
    }

    private function createUser(string $login): User
    {
        $user = (new User())->setLogin($login)->setName("Name of $login")->setRoles([])->setPassword('unused');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function secretHasher(): PasswordHasherInterface
    {
        return static::getContainer()->get('league.oauth2_server.password_hasher');
    }

    private function response(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
