<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

final class TrustedProxiesTest extends WebTestCase
{
    private const string LOGIN = 'proxy-user';
    private const array FORWARDED = [
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'notes.example',
        'HTTP_X_FORWARDED_PORT' => '443',
        'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
    ];

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $_SERVER['SYMFONY_TRUSTED_PROXIES'] = $_ENV['SYMFONY_TRUSTED_PROXIES'] = 'private_ranges';
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        unset($_SERVER['SYMFONY_TRUSTED_PROXIES'], $_ENV['SYMFONY_TRUSTED_PROXIES']);
        Request::setTrustedProxies([], -1);
        parent::tearDown();
    }

    public function testUsesForwardedSchemeAndHostFromTrustedProxy(): void
    {
        $this->client->request('POST', '/mcp', server: [...self::FORWARDED, 'REMOTE_ADDR' => '10.89.0.2']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer resource_metadata="https://notes.example/.well-known/oauth-protected-resource/mcp"');
    }

    public function testIgnoresForwardedHeadersFromOtherAddresses(): void
    {
        $this->client->request('POST', '/mcp', server: [...self::FORWARDED, 'REMOTE_ADDR' => '198.51.100.7']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"');
    }

    public function testAcceptsSameOriginRequestBehindProxy(): void
    {
        $user = (new User())->setLogin(self::LOGIN)->setName('Proxy user')->setRoles([])->setPassword('unused');
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('POST', '/api/note/create', server: [
            ...self::FORWARDED,
            'REMOTE_ADDR' => '10.89.0.2',
            'HTTP_ORIGIN' => 'https://notes.example',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['title' => 'Note', 'content' => '', 'parentId' => null, 'aiAccess' => 'full', 'type' => 'note']));

        self::assertResponseStatusCodeSame(201);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', self::LOGIN)->execute();
    }
}
