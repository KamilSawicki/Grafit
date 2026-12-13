<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\AiKey;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AiKeysControllerTest extends WebTestCase
{
    private const array LOGINS = ['ai-keys-user', 'ai-keys-admin'];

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

    public function testUserRegistersReplacesAndRemovesOwnKey(): void
    {
        $this->login('ai-keys-user');

        $this->client->jsonRequest('GET', '/api/ai-keys');
        self::assertResponseIsSuccessful();
        $keys = $this->json();
        self::assertNull($keys['own']);
        self::assertNull($keys['system']);
        self::assertSame(['anthropic', 'openai', 'gemini', 'mistral'], array_column($keys['providers'], 'id'));
        foreach ($keys['providers'] as $provider) {
            self::assertContains($provider['defaultModel'], $provider['models']);
        }

        $this->client->jsonRequest('PUT', '/api/ai-keys/own', ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5']);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PUT', '/api/ai-keys/own', ['provider' => 'anthropic', 'model' => 'gpt-5.5', 'apiKey' => 'sk-ant-secret-1234']);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PUT', '/api/ai-keys/own', ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'apiKey' => 'sk-ant-secret-1234']);
        self::assertResponseIsSuccessful();
        self::assertSame(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'hint' => '1234'], $this->json());

        $stored = $this->em->getRepository(AiKey::class)->findOneBy(['user' => $this->user('ai-keys-user')]);
        self::assertStringNotContainsString('sk-ant-secret', $stored->secret);
        self::assertStringNotContainsString('sk-ant-secret', (string) $this->client->getResponse()->getContent());

        $this->client->jsonRequest('PUT', '/api/ai-keys/own', ['provider' => 'anthropic', 'model' => 'claude-haiku-5-5']);
        self::assertResponseIsSuccessful();
        self::assertSame('1234', $this->json()['hint']);

        $this->client->jsonRequest('PUT', '/api/ai-keys/own', ['provider' => 'mistral', 'model' => 'mistral-large-latest']);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('DELETE', '/api/ai-keys/own');
        self::assertResponseStatusCodeSame(204);
        $this->client->jsonRequest('GET', '/api/ai-keys');
        self::assertNull($this->json()['own']);
    }

    public function testOnlyAdminManagesSystemKeyAndOthersSeeItWithoutHint(): void
    {
        $this->login('ai-keys-user');
        $this->client->jsonRequest('PUT', '/api/ai-keys/system', ['provider' => 'openai', 'model' => 'gpt-5.5', 'apiKey' => 'sk-proj-system-9876']);
        self::assertResponseStatusCodeSame(403);

        $this->login('ai-keys-admin', admin: true);
        $this->client->jsonRequest('PUT', '/api/ai-keys/system', ['provider' => 'openai', 'model' => 'gpt-5.5', 'apiKey' => 'sk-proj-system-9876']);
        self::assertResponseIsSuccessful();
        self::assertSame('9876', $this->json()['hint']);

        $this->login('ai-keys-user');
        $this->client->jsonRequest('GET', '/api/ai-keys');
        self::assertSame(['provider' => 'openai', 'model' => 'gpt-5.5', 'hint' => null], $this->json()['system']);
        $this->client->jsonRequest('DELETE', '/api/ai-keys/system');
        self::assertResponseStatusCodeSame(403);

        $this->login('ai-keys-admin', admin: true);
        $this->client->jsonRequest('DELETE', '/api/ai-keys/system');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->em->getRepository(AiKey::class)->findOneBy(['user' => null]));
    }

    private function login(string $login, bool $admin = false): void
    {
        $user = $this->user($login);

        if ($user === null) {
            $user = (new User())->setLogin($login)->setName("Name of $login")->setPassword('unused')->setRoles($admin ? ['ROLE_ADMIN'] : []);
            $this->em->persist($user);
            $this->em->flush();
        }

        $this->client->loginUser($user);
    }

    private function user(string $login): ?User
    {
        return $this->em->getRepository(User::class)->findOneBy(['login' => $login]);
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.AiKey::class.' k WHERE k.user IS NULL')->execute();
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
