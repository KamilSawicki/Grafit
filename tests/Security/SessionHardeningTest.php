<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SessionHardeningTest extends WebTestCase
{
    private const string LOGIN = 'session-user';
    private const string SESSION_COOKIE = 'MOCKSESSID';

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

    public function testSessionCookieIsHttpOnlyAndLax(): void
    {
        $this->client->request('GET', '/login');

        $cookie = $this->sessionCookie();
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertSame('auto', static::getContainer()->getParameter('session.storage.options')['cookie_secure']);
    }

    public function testSessionsAreStoredInPostgresql(): void
    {
        self::assertInstanceOf(PdoSessionHandler::class, static::getContainer()->get('session.handler'));

        $handler = new PdoSessionHandler($this->em->getConnection()->getNativeConnection());
        $id = bin2hex(random_bytes(16));

        try {
            $handler->open('', 'test');
            self::assertTrue($handler->write($id, 'data'));
            $handler->close();

            $handler->open('', 'test');
            self::assertSame('data', $handler->read($id));
            $handler->close();
        } finally {
            $handler->destroy($id);
            $handler->close();
        }
    }

    public function testRefusesCrossSiteRequestsThatChangeData(): void
    {
        $this->client->loginUser($this->createUser());

        foreach ([
            ['HTTP_SEC_FETCH_SITE' => 'cross-site'],
            ['HTTP_SEC_FETCH_SITE' => 'same-site'],
            ['HTTP_ORIGIN' => 'https://evil.example'],
            ['HTTP_ORIGIN' => 'null'],
            ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'http://localhost'],
        ] as $headers) {
            $this->createNote($headers);
            self::assertResponseStatusCodeSame(403, json_encode($headers));
        }

        foreach ([
            [],
            ['HTTP_SEC_FETCH_SITE' => 'same-origin'],
            ['HTTP_ORIGIN' => 'http://localhost'],
        ] as $headers) {
            $this->createNote($headers);
            self::assertResponseStatusCodeSame(201, json_encode($headers));
        }

        $this->client->request('GET', '/api/me', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertResponseIsSuccessful();
    }

    public function testCrossSiteCheckSkipsTokenBasedEndpoints(): void
    {
        $this->client->request('POST', '/mcp', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(401);
    }

    public function testAppPagesHaveContentSecurityPolicy(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/app');

        self::assertResponseIsSuccessful();
        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self'", $policy);
        self::assertStringContainsString("frame-ancestors 'none'", $policy);
        self::assertStringContainsString("object-src 'none'", $policy);
        self::assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $policy);
        self::assertSelectorExists('head script[src="/theme.js"]');
        self::assertSelectorNotExists('script:not([src]):not([type="application/json"])');

        $this->client->request('GET', '/login');
        self::assertResponseHeaderSame('Content-Security-Policy', $policy);
    }

    /**
     * @param array<string, string> $headers
     */
    private function createNote(array $headers): void
    {
        $this->client->request('POST', '/api/note/create', server: [...$headers, 'CONTENT_TYPE' => 'application/json'], content: json_encode(['title' => 'Note', 'content' => '', 'parentId' => null, 'aiAccess' => 'full', 'type' => 'note']));
    }

    private function sessionCookie(): Cookie
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === self::SESSION_COOKIE) {
                return $cookie;
            }
        }

        self::fail('The response sets no session cookie.');
    }

    private function createUser(): User
    {
        $user = (new User())->setLogin(self::LOGIN)->setName('Session user')->setRoles([]);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret'));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', self::LOGIN)->execute();
    }
}
