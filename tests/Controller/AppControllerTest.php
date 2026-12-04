<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AppControllerTest extends WebTestCase
{
    #[DataProvider('frontendPaths')]
    public function testServesVueAppForEveryFrontendPath(string $path): void
    {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('div#app');
    }

    public static function frontendPaths(): iterable
    {
        yield 'root' => ['/app'];
        yield 'nested path' => ['/app/notes/some-note'];
    }

    public function testEmbedsFrontendTranslationsForRequestLocale(): void
    {
        $client = $this->createAuthenticatedClient();
        $crawler = $client->request('GET', '/app');

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorExists('html[data-theme="system"]');

        $translations = json_decode($crawler->filter('script#translations')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Settings', $translations['messages']['sidebar.settings']);
        self::assertSame('Search the tree…', $translations['fields']['sidebar.search.placeholder']);
    }

    public function testRootRedirectsAnonymousUserToLogin(): void
    {
        $client = static::createClient();
        $this->ensureUser();
        $client->request('GET', '/');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testRootRedirectsLoggedInUserToApp(): void
    {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/');

        self::assertResponseRedirects('/app');
    }

    public function testRejectsNonGetRequests(): void
    {
        $client = static::createClient();
        $client->request('POST', '/app');

        self::assertResponseStatusCodeSame(405);
    }

    private function createAuthenticatedClient(): KernelBrowser
    {
        $client = static::createClient();

        return $client->loginUser($this->ensureUser());
    }

    private function ensureUser(): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $user = $em->getRepository(User::class)->findOneBy(['login' => 'app-test'])
            ?? (new User())->setLogin('app-test')->setName('App Test')->setPassword('unused');
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
