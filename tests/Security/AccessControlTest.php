<?php

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccessControlTest extends WebTestCase
{
    public function testLoginPageIsPublic(): void
    {
        $client = static::createClient();
        $this->ensureUser();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
    }

    #[DataProvider('protectedPaths')]
    public function testRequiresLoginForAppPaths(string $path): void
    {
        $client = static::createClient();
        $this->ensureUser();
        $client->request('GET', $path);

        self::assertResponseRedirects('http://localhost/login');
    }

    public static function protectedPaths(): iterable
    {
        yield 'root' => ['/app'];
        yield 'path containing login' => ['/app/notes/login'];
        yield 'path starting with login' => ['/app/login-help'];
    }

    private function ensureUser(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        if ($em->getRepository(User::class)->count([]) === 0) {
            $em->persist((new User())->setLogin('access-test')->setName('Access Test')->setPassword('unused'));
            $em->flush();
        }
    }
}
