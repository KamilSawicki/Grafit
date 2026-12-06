<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Note;
use App\Entity\User;
use App\Entity\UserCss;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UsersControllerTest extends WebTestCase
{
    private const array LOGINS = ['users-admin', 'users-user', 'users-new', 'users-renamed'];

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

    public function testOnlyAdminManagesUsers(): void
    {
        $user = $this->createUser('users-user');
        $this->client->loginUser($user);

        $this->client->jsonRequest('GET', '/api/user');
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('POST', '/api/user/create', ['name' => 'N', 'login' => 'users-new', 'password' => 'x']);
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('PUT', "/api/user/{$user->getId()}/edit", ['name' => 'N', 'login' => 'users-user', 'role' => 'admin']);
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('DELETE', "/api/user/{$user->getId()}");
        self::assertResponseStatusCodeSame(403);
    }

    public function testListReturnsAccounts(): void
    {
        $admin = $this->createUser('users-admin', admin: true);
        $user = $this->createUser('users-user');
        $user->setLastLoginAt(new \DateTimeImmutable('2026-11-23T09:12:00+00:00'));
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->jsonRequest('GET', '/api/user');

        self::assertResponseIsSuccessful();
        $users = array_column($this->response(), null, 'login');
        self::assertSame([
            'id' => (string) $admin->getId(),
            'name' => 'Name of users-admin',
            'login' => 'users-admin',
            'role' => 'admin',
            'lastLoginAt' => null,
        ], $users['users-admin']);
        self::assertSame('user', $users['users-user']['role']);
        self::assertSame('2026-11-23T09:12:00+00:00', $users['users-user']['lastLoginAt']);
    }

    public function testCreateValidatesAndHashesPassword(): void
    {
        $this->client->loginUser($this->createUser('users-admin', admin: true));

        $this->client->jsonRequest('POST', '/api/user/create', ['name' => ' ', 'login' => 'users-new']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['name', 'password'], array_column($this->response()['violations'], 'propertyPath'));

        $this->client->jsonRequest('POST', '/api/user/create', ['name' => 'Taken', 'login' => 'users-admin', 'password' => 'secret']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['propertyPath' => 'login', 'title' => 'This login is already taken.']], array_map(
            fn (array $violation) => ['propertyPath' => $violation['propertyPath'], 'title' => $violation['title']],
            $this->response()['violations'],
        ));

        $this->client->jsonRequest('POST', '/api/user/create', ['name' => ' New User ', 'login' => 'users-new', 'role' => 'admin', 'password' => 'secret']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['name' => 'New User', 'login' => 'users-new', 'role' => 'admin', 'lastLoginAt' => null], array_diff_key($this->response(), ['id' => true]));

        $created = $this->em->getRepository(User::class)->findOneBy(['login' => 'users-new']);
        self::assertNotNull($created);
        self::assertContains('ROLE_ADMIN', $created->getRoles());

        $notes = $this->em->getRepository(Note::class)->findBy(['user' => $created], ['id' => 'ASC']);
        self::assertCount(2, $notes);
        self::assertSame(['Welcome to NotingApp', 'Markdown syntax'], array_map(static fn (Note $note) => $note->title, $notes));
        self::assertSame('Welcome to NotingApp', $notes[0]->title);
        self::assertStringStartsWith("# Welcome to NotingApp, New User!\n", $notes[0]->content);
        self::assertSame('users-new', $notes[0]->createdBy);
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($created, 'secret'));
    }

    public function testEditKeepsPasswordWhenEmpty(): void
    {
        $this->client->loginUser($this->createUser('users-admin', admin: true));
        $user = $this->createUser('users-user', password: 'old');
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $this->client->jsonRequest('PUT', "/api/user/{$user->getId()}/edit", ['name' => 'Renamed', 'login' => 'users-renamed', 'role' => 'admin', 'password' => '']);
        self::assertResponseIsSuccessful();
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertNotNull($user);
        self::assertSame('users-renamed', $user->getLogin());
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertTrue($hasher->isPasswordValid($user, 'old'));

        $this->client->jsonRequest('PUT', "/api/user/{$user->getId()}/edit", ['name' => 'Renamed', 'login' => 'users-renamed', 'role' => 'user', 'password' => 'new']);
        self::assertResponseIsSuccessful();
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertNotNull($user);
        self::assertNotContains('ROLE_ADMIN', $user->getRoles());
        self::assertTrue($hasher->isPasswordValid($user, 'new'));
    }

    public function testAdminEditsOwnAccountAndStaysLoggedIn(): void
    {
        $admin = $this->createUser('users-admin', admin: true);
        $this->client->loginUser($admin);

        $this->client->jsonRequest('PUT', "/api/user/{$admin->getId()}/edit", ['name' => 'Admin', 'login' => 'users-admin', 'role' => 'user']);
        self::assertResponseStatusCodeSame(400);

        $this->client->jsonRequest('PUT', "/api/user/{$admin->getId()}/edit", ['name' => 'Admin', 'login' => 'users-renamed', 'role' => 'admin', 'password' => 'new']);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame('users-renamed', $this->response()['login']);
    }

    public function testDeleteRemovesAccountWithItsData(): void
    {
        $admin = $this->createUser('users-admin', admin: true);
        $user = $this->createUser('users-user');
        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/note/create', ['title' => 'Note', 'content' => 'x']);
        $noteId = $this->response()['note'];
        $this->client->jsonRequest('PUT', '/api/user-css', ['css' => 'p {}']);

        $this->client->loginUser($admin);
        $this->client->jsonRequest('DELETE', "/api/user/{$admin->getId()}");
        self::assertResponseStatusCodeSame(400);

        $this->client->jsonRequest('DELETE', "/api/user/{$user->getId()}");
        self::assertResponseStatusCodeSame(204);
        $this->em->clear();
        self::assertNull($this->em->find(User::class, $user->getId()));
        self::assertNull($this->em->find(Note::class, $noteId));
        self::assertSame(0, $this->em->getRepository(UserCss::class)->count(['user' => $user->getId()]));
    }

    public function testLoginUpdatesLastLoginAt(): void
    {
        $this->createUser('users-user', password: 'secret');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['_username' => 'users-user', '_password' => 'secret']);
        self::assertResponseRedirects();

        $this->em->clear();
        $lastLoginAt = $this->em->getRepository(User::class)->findOneBy(['login' => 'users-user'])->getLastLoginAt();
        self::assertNotNull($lastLoginAt);
        self::assertEqualsWithDelta(time(), $lastLoginAt->getTimestamp(), 60);
    }

    private function createUser(string $login, bool $admin = false, string $password = 'unused'): User
    {
        $user = (new User())->setLogin($login)->setName("Name of $login")->setRoles($admin ? ['ROLE_ADMIN'] : []);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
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
