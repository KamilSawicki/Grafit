<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\SystemConfig;
use App\Entity\User;
use App\Service\DomainVerifier;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SetupControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /**
     * @var list<string>
     */
    private array $requestedUrls = [];

    /**
     * @var \Closure(string): MockResponse
     */
    private \Closure $respond;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->respond = fn () => throw new TransportException('Unreachable.');
        static::getContainer()->set('http_client', new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requestedUrls[] = $url;

            return ($this->respond)($url);
        }));
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->createQuery('DELETE FROM '.User::class)->execute();
        $this->purgeConfig();
    }

    protected function tearDown(): void
    {
        $this->purgeConfig();
        parent::tearDown();
    }

    public function testRedirectsToSetupWhileThereAreNoUsers(): void
    {
        foreach (['/', '/login', '/app/notes/1'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/setup', 302, $path);
        }

        $this->client->request('GET', '/setup');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('div#app');
        self::assertSelectorExists('html[lang="en"]');
    }

    public function testShowsStateWithCurrentHostAsDefaultDomain(): void
    {
        $this->client->jsonRequest('GET', '/api/setup');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'language' => 'en',
            'languages' => [['code' => 'en', 'name' => 'English'], ['code' => 'pl', 'name' => 'Polski']],
            'domain' => 'localhost',
        ], $this->response());
    }

    public function testLanguageBecomesTheApplicationLocale(): void
    {
        $this->client->jsonRequest('PUT', '/api/setup/language', ['language' => 'de']);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('PUT', '/api/setup/language', ['language' => 'pl']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('pl', $this->configValue('locale'));

        $crawler = $this->client->request('GET', '/setup');
        self::assertSelectorExists('html[lang="pl"]');
        $translations = json_decode($crawler->filter('script#translations')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Witaj w aplikacji Grafit', $translations['messages']['setup.welcome.title']);

        $this->client->jsonRequest('GET', '/api/setup');
        self::assertSame('pl', $this->response()['language']);
    }

    public function testDomainIsValidatedAndSaved(): void
    {
        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'https://notes.example.com/path']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['domain'], array_column($this->response()['violations'], 'propertyPath'));

        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'Notes.Example.com']);
        self::assertResponseIsSuccessful();
        self::assertSame('notes.example.com', $this->configValue('domain'));

        $this->client->jsonRequest('GET', '/api/setup');
        self::assertSame('notes.example.com', $this->response()['domain']);
    }

    public function testDomainMayContainPort(): void
    {
        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'notes.example.com:99999']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['port'], array_column($this->response()['violations'], 'propertyPath'));

        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'bad_host:8080']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['host'], array_column($this->response()['violations'], 'propertyPath'));

        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'Notes.Example.com:8443']);
        self::assertResponseIsSuccessful();
        self::assertSame('notes.example.com:8443', $this->configValue('domain'));
        self::assertStringStartsWith('https://notes.example.com:8443/api/setup/domain/verify/', $this->requestedUrls[0]);
    }

    public function testDomainIsVerifiedWithTokenServedByTheApplication(): void
    {
        $verifier = static::getContainer()->get(DomainVerifier::class);
        $this->respond = fn (string $url) => new MockResponse('', [
            'http_code' => $verifier->isValidToken(basename((string) parse_url($url, \PHP_URL_PATH))) ? 204 : 404,
        ]);

        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'notes.example.com']);

        self::assertResponseIsSuccessful();
        self::assertSame(['verified' => true], $this->response());
        self::assertCount(1, $this->requestedUrls);
        self::assertMatchesRegularExpression('#^https://notes\.example\.com/api/setup/domain/verify/[0-9a-f]{32}$#', $this->requestedUrls[0]);
        self::assertFalse($verifier->isValidToken(basename($this->requestedUrls[0])));
    }

    public function testUnverifiedDomainIsStillSaved(): void
    {
        $this->client->jsonRequest('PUT', '/api/setup/domain', ['domain' => 'notes.example.com']);

        self::assertResponseIsSuccessful();
        self::assertSame(['verified' => false], $this->response());
        self::assertSame('notes.example.com', $this->configValue('domain'));
        self::assertSame(['https', 'http'], array_map(fn (string $url) => parse_url($url, \PHP_URL_SCHEME), $this->requestedUrls));
    }

    public function testVerifyEndpointAcceptsOnlyTheCachedToken(): void
    {
        $cache = static::getContainer()->get(CacheItemPoolInterface::class);

        $cache->save($cache->getItem('setup_domain_token')->set('expected-token'));
        $this->client->request('GET', '/api/setup/domain/verify/expected-token');
        self::assertResponseStatusCodeSame(204);

        $cache->save($cache->getItem('setup_domain_token')->set('expected-token'));
        $this->client->request('GET', '/api/setup/domain/verify/wrong-token');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCreatesAdministratorAndSignsIn(): void
    {
        $this->client->jsonRequest('POST', '/api/setup/admin', ['name' => ' ', 'login' => 'setup-admin']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['name', 'password'], array_column($this->response()['violations'], 'propertyPath'));

        $this->client->jsonRequest('POST', '/api/setup/admin', ['name' => ' First Admin ', 'login' => 'setup-admin', 'role' => 'user', 'password' => 'secret']);
        self::assertResponseStatusCodeSame(204);

        $this->em->clear();
        $admin = $this->em->getRepository(User::class)->findOneBy(['login' => 'setup-admin']);
        self::assertNotNull($admin);
        self::assertSame('First Admin', $admin->getName());
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertNotNull($admin->getLastLoginAt());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, 'secret'));

        $this->client->jsonRequest('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame(['login' => 'setup-admin', 'isAdmin' => true], array_intersect_key($this->response(), ['login' => true, 'isAdmin' => true]));

        $this->client->jsonRequest('POST', '/api/setup/admin', ['name' => 'Second', 'login' => 'setup-second', 'password' => 'secret']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testAdministratorGetsWelcomeNoteInApplicationLanguage(): void
    {
        $this->client->jsonRequest('PUT', '/api/setup/language', ['language' => 'pl']);
        $this->client->jsonRequest('POST', '/api/setup/admin', ['name' => 'Anna & Co', 'login' => 'setup-admin', 'password' => 'secret']);
        self::assertResponseStatusCodeSame(204);

        $this->em->clear();
        $notes = $this->em->getRepository(Note::class)->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $notes);
        self::assertSame('Składnia Markdown', $notes[1]->title);
        self::assertSame($notes[0], $notes[1]->parent);
        self::assertSame('setup-admin', $notes[0]->user->getLogin());
        self::assertSame('Witaj w aplikacji Grafit', $notes[0]->title);
        self::assertStringStartsWith("# Witaj w aplikacji Grafit, Anna & Co!\n", $notes[0]->content);
        self::assertSame($notes[0]->contentHash(), $notes[0]->hash);
        self::assertSame('setup-admin', $notes[0]->createdBy);

        $revisions = $this->em->getRepository(NoteRevision::class)->findBy(['note' => $notes[0]]);
        self::assertCount(1, $revisions);
        self::assertSame($notes[0]->content, $revisions[0]->content);
        self::assertSame('setup-admin', $revisions[0]->createdBy);
    }

    public function testSetupIsClosedOnceAUserExists(): void
    {
        $this->em->persist((new User())->setLogin('setup-test')->setName('Setup Test')->setPassword('unused'));
        $this->em->flush();

        $this->client->request('GET', '/setup');
        self::assertResponseRedirects('/');

        foreach ([['GET', '/api/setup', []], ['PUT', '/api/setup/language', ['language' => 'pl']], ['PUT', '/api/setup/domain', ['domain' => 'example.com']], ['GET', '/api/setup/domain/verify/token', []]] as [$method, $uri, $body]) {
            $this->client->jsonRequest($method, $uri, $body);
            self::assertResponseStatusCodeSame(404, "$method $uri");
        }
        self::assertNull($this->configValue('locale'));
    }

    private function configValue(string $key): ?string
    {
        $this->em->clear();

        return $this->em->find(SystemConfig::class, $key)?->value;
    }

    private function response(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function purgeConfig(): void
    {
        $this->em->createQuery('DELETE FROM '.SystemConfig::class.' c WHERE c.key IN (:keys)')->setParameter('keys', ['locale', 'domain'])->execute();
    }
}
