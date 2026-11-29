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
        yield 'root' => ['/'];
        yield 'nested path' => ['/notes/some-note'];
    }

    public function testEmbedsFrontendTranslationsForRequestLocale(): void
    {
        $client = $this->createAuthenticatedClient();
        $crawler = $client->request('GET', '/');

        self::assertSelectorExists('html[lang="en"]');

        $translations = json_decode($crawler->filter('script#translations')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Settings', $translations['messages']['sidebar.settings']);
        self::assertSame('Search the tree…', $translations['fields']['sidebar.search.placeholder']);
    }

    public function testRejectsNonGetRequests(): void
    {
        $client = static::createClient();
        $client->request('POST', '/');

        self::assertResponseStatusCodeSame(405);
    }

    private function createAuthenticatedClient(): KernelBrowser
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $user = $em->getRepository(User::class)->findOneBy(['username' => 'app-test'])
            ?? (new User())->setUsername('app-test')->setPassword('unused');
        $em->persist($user);
        $em->flush();

        return $client->loginUser($user);
    }
}
