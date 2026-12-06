<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserControllerTest extends WebTestCase
{
    public function testUserChangesOwnPassword(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->purge($em);

        $user = (new User())->setLogin('password-user')->setName('Password User');
        $user->setPassword($hasher->hashPassword($user, 'old'));
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        $client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => 'wrong', 'newPassword' => 'new']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['currentPassword'], $this->violationPaths($client->getResponse()->getContent()));

        $client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => 'old', 'newPassword' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['newPassword'], $this->violationPaths($client->getResponse()->getContent()));

        $client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => 'old', 'newPassword' => 'new']);
        self::assertResponseStatusCodeSame(204);

        $em->clear();
        $user = $em->getRepository(User::class)->findOneBy(['login' => 'password-user']);
        self::assertNotNull($user);
        self::assertTrue($hasher->isPasswordValid($user, 'new'));

        $client->jsonRequest('GET', '/api/me');
        self::assertResponseIsSuccessful();

        $this->purge($em);
    }

    public function testRequiresLogin(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $em->persist((new User())->setLogin('password-user')->setName('Password User')->setPassword('unused'));
        $em->flush();

        $client->jsonRequest('PUT', '/api/me/password', ['currentPassword' => 'a', 'newPassword' => 'b']);

        self::assertResponseStatusCodeSame(401);
        $this->purge($em);
    }

    /**
     * @return list<string>
     */
    private function violationPaths(string|false $content): array
    {
        return array_column(json_decode((string) $content, true)['violations'], 'propertyPath');
    }

    private function purge(EntityManagerInterface $em): void
    {
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', 'password-user')->execute();
    }
}
