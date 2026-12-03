<?php

namespace App\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccessControlTest extends WebTestCase
{
    public function testLoginPageIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
    }

    #[DataProvider('protectedPaths')]
    public function testRequiresLoginForAppPaths(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        self::assertResponseRedirects('http://localhost/login');
    }

    public static function protectedPaths(): iterable
    {
        yield 'root' => ['/app'];
        yield 'path containing login' => ['/app/notes/login'];
        yield 'path starting with login' => ['/app/login-help'];
    }
}
