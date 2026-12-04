<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SessionExpiryTest extends WebTestCase
{
    private const string LOGIN = 'session-user';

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

    public function testApiReturnsUnauthorizedInsteadOfRedirect(): void
    {
        $this->createUser();

        $this->client->jsonRequest('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(401, json_decode((string) $this->client->getResponse()->getContent(), true)['status']);
    }

    public function testPagesStillRedirectToLoginAndReturnAfterSignIn(): void
    {
        $this->createUser();

        $this->client->request('GET', '/app/notes/1');
        self::assertResponseRedirects('/login');

        $this->signIn();
        self::assertResponseRedirects('http://localhost/app/notes/1');
    }

    public function testApiRequestIsNotRememberedAsTargetPath(): void
    {
        $this->createUser();

        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);

        $this->signIn();
        self::assertResponseRedirects('/app');
    }

    public function testSessionEndsWhenPasswordChangesElsewhere(): void
    {
        $this->createUser();
        $this->signIn();
        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseIsSuccessful();

        $user = $this->em->getRepository(User::class)->findOneBy(['login' => self::LOGIN]);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'changed'));
        $this->em->flush();

        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    private function signIn(): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['_username' => self::LOGIN, '_password' => 'secret']);
    }

    private function createUser(): User
    {
        $user = (new User())->setLogin(self::LOGIN)->setName('Session User');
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
