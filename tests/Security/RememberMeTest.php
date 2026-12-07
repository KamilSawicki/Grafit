<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RememberMeTest extends WebTestCase
{
    private const string LOGIN = 'remember-user';
    private const string COOKIE = 'REMEMBERME';
    private const int LIFETIME = 180 * 24 * 60 * 60;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
        $this->createUser();
    }

    protected function tearDown(): void
    {
        $this->purge();
        parent::tearDown();
    }

    public function testLoginPageOffersRememberMe(): void
    {
        $this->client->request('GET', '/login');

        self::assertSelectorExists('input[type="checkbox"][name="_remember_me"]:not([checked])');
        self::assertSelectorTextContains('label.checkbox', 'Remember me for 180 days');
    }

    public function testSessionIsNotRememberedByDefault(): void
    {
        $this->signIn(remember: false);

        self::assertNull($this->client->getCookieJar()->get(self::COOKIE));

        $this->endSession();
        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    public function testRememberedUserIsSignedInAfterSessionEnds(): void
    {
        $this->signIn(remember: true);

        $cookie = $this->client->getCookieJar()->get(self::COOKIE);
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertEqualsWithDelta(time() + self::LIFETIME, (int) $cookie->getExpiresTime(), 60);

        $this->endSession();
        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseIsSuccessful();
    }

    public function testPasswordChangeInvalidatesRememberedLogin(): void
    {
        $this->signIn(remember: true);

        $user = $this->em->getRepository(User::class)->findOneBy(['login' => self::LOGIN]);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'changed'));
        $this->em->flush();

        $this->endSession();
        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    public function testLogoutForgetsUser(): void
    {
        $this->signIn(remember: true);

        $this->client->request('GET', '/logout');
        self::assertNull($this->client->getCookieJar()->get(self::COOKIE));

        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    private function signIn(bool $remember): void
    {
        $this->client->request('GET', '/login');
        $form = $this->client->getCrawler()->selectButton('Sign in')->form([
            '_username' => self::LOGIN,
            '_password' => 'secret',
        ]);
        if ($remember) {
            $form['_remember_me']->tick();
        }
        $this->client->submit($form);
        self::assertResponseRedirects('/app');
    }

    private function endSession(): void
    {
        foreach ($this->client->getCookieJar()->all() as $cookie) {
            if ($cookie->getName() !== self::COOKIE) {
                $this->client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
    }

    private function createUser(): void
    {
        $user = (new User())->setLogin(self::LOGIN)->setName('Remember User');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret'));
        $this->em->persist($user);
        $this->em->flush();
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', self::LOGIN)->execute();
    }
}
