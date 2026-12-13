<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Share;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ShareTest extends WebTestCase
{
    private const array LOGINS = ['share-owner', 'share-other'];
    private const string CONTENT = "# Plan\n\nPIN: #[hidden](1234)(PIN karty)";
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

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

    public function testOwnerCreatesListsAndRevokesShares(): void
    {
        $this->login('share-owner');
        $noteId = $this->createNote();

        $this->client->jsonRequest('POST', "/api/note/$noteId/shares", ['mode' => 'anonymous', 'expiresInDays' => 5]);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('POST', "/api/note/$noteId/shares", ['mode' => 'anonymous', 'expiresInDays' => 7]);
        self::assertResponseStatusCodeSame(201);
        $share = $this->json();
        self::assertSame('anonymous', $share['mode']);
        self::assertFalse($share['pinned']);
        self::assertTrue($share['censored']);
        self::assertMatchesRegularExpression('#^http://localhost/s/[A-Za-z0-9_-]{43}$#', $share['urls']['page']);
        self::assertSame($share['urls']['page'].'.pdf', $share['urls']['pdf']);
        self::assertSame($share['urls']['page'].'.md', $share['urls']['md']);
        self::assertEqualsWithDelta(time() + 7 * 86400, strtotime($share['expiresAt']), 60);

        $this->client->jsonRequest('POST', "/api/note/$noteId/shares", ['mode' => 'full', 'expiresInDays' => null]);
        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->json()['expiresAt']);

        $this->client->jsonRequest('GET', "/api/note/$noteId/shares");
        self::assertCount(2, $this->json());

        $this->login('share-other');
        $this->client->jsonRequest('GET', "/api/note/$noteId/shares");
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('DELETE', "/api/note/$noteId/shares/{$share['id']}");
        self::assertResponseStatusCodeSame(404);

        $this->login('share-owner');
        $this->client->jsonRequest('DELETE', "/api/note/$noteId/shares/{$share['id']}");
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', $share['urls']['page']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSharedPageIsPublicAndCensoredByDefault(): void
    {
        $this->login('share-owner');
        $noteId = $this->createNote();
        $full = $this->share($noteId, 'full');
        $anonymous = $this->share($noteId, 'anonymous');
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', $full['urls']['page']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.print__header', 'Name of share-owner');
        self::assertSame('noindex, nofollow', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertStringNotContainsString('1234', (string) $this->client->getResponse()->getContent());
        $data = $this->printData();
        self::assertTrue($data['censored']);
        self::assertSame("# Plan\n\nPIN: #[hidden]()(PIN karty)", $data['content']);

        $this->client->request('GET', $anonymous['urls']['page']);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.print__header');
        self::assertStringNotContainsString('share-owner', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', $full['urls']['md']);
        self::assertResponseIsSuccessful();
        self::assertSame('text/markdown; charset=UTF-8', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame("# Plan\n\nPIN: #[hidden]()(PIN karty)", $this->client->getResponse()->getContent());

        $this->client->request('GET', $anonymous['urls']['pdf']);
        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        $pdf = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('anonymous=1', $pdf);
        self::assertStringContainsString('censored=1', $pdf);

        $this->client->request('GET', '/s/'.str_repeat('a', 43));
        self::assertResponseStatusCodeSame(404);
    }

    public function testShareCanShowSensitiveData(): void
    {
        $this->login('share-owner');
        $noteId = $this->createNote();
        $this->client->jsonRequest('POST', "/api/note/$noteId/shares", ['mode' => 'anonymous', 'censored' => false]);
        self::assertResponseStatusCodeSame(201);
        $share = $this->json();
        self::assertFalse($share['censored']);
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', $share['urls']['page']);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.print__header');
        $data = $this->printData();
        self::assertFalse($data['censored']);
        self::assertSame(self::CONTENT, $data['content']);

        $this->client->request('GET', $share['urls']['md']);
        self::assertSame(self::CONTENT, $this->client->getResponse()->getContent());

        $this->client->request('GET', $share['urls']['pdf']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('censored=0', (string) $this->client->getResponse()->getContent());
    }

    public function testExpiredShareIsNotFound(): void
    {
        $this->login('share-owner');
        $share = $this->share($this->createNote(), 'full');

        $entity = $this->em->getRepository(Share::class)->findOneBy(['id' => (int) $share['id']]);
        self::assertNotNull($entity);
        $entity->expiresAt = new \DateTimeImmutable('-1 minute');
        $this->em->flush();

        $this->client->request('GET', $share['urls']['page']);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('GET', "/api/note/{$entity->note->id}/shares");
        self::assertSame([], $this->json());
    }

    public function testPinnedShareShowsSavedVersion(): void
    {
        $this->login('share-owner');
        $noteId = $this->createNote();
        $this->client->jsonRequest('POST', "/api/note/$noteId/shares", ['mode' => 'full', 'pinVersion' => true]);
        $share = $this->json();
        self::assertTrue($share['pinned']);

        $this->client->jsonRequest('PUT', "/api/note/$noteId/edit", ['title' => 'Plan', 'content' => 'Changed later']);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', $share['urls']['md']);
        self::assertSame("# Plan\n\nPIN: #[hidden]()(PIN karty)", $this->client->getResponse()->getContent());
    }

    public function testSharedImagesAreReachableOnlyThroughTheShare(): void
    {
        $this->login('share-owner');
        $noteId = $this->createNote();
        $path = (string) tempnam(sys_get_temp_dir(), 'upload-');
        file_put_contents($path, (string) base64_decode(self::PNG));
        $this->client->request('POST', "/api/note/$noteId/attachments", files: ['file' => new UploadedFile($path, 'a.png', test: true)]);
        $imageId = $this->json()['id'];
        $this->client->request('POST', "/api/note/$noteId/attachments", files: ['file' => new UploadedFile($path, 'b.png', test: true)]);
        $unusedId = $this->json()['id'];
        @unlink($path);

        $this->client->jsonRequest('PUT', "/api/note/$noteId/edit", ['title' => 'Plan', 'content' => "![a](/attachments/$imageId)"]);
        $share = $this->share($noteId, 'full');
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', $share['urls']['md']);
        self::assertSame("![a]({$share['urls']['page']}/attachments/$imageId)", $this->client->getResponse()->getContent());

        $this->client->request('GET', $share['urls']['page']);
        $printed = $this->printData()['attachments'];
        $sharePath = (string) parse_url($share['urls']['page'], \PHP_URL_PATH);
        self::assertSame(["/attachments/$imageId" => "$sharePath/attachments/$imageId"], $printed);

        $this->client->request('GET', "$sharePath/attachments/$imageId");
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));

        $this->client->request('GET', "$sharePath/attachments/$unusedId");
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function share(int $noteId, string $mode): array
    {
        $this->client->jsonRequest('POST', "/api/note/$noteId/shares", ['mode' => $mode]);
        self::assertResponseStatusCodeSame(201);

        return $this->json();
    }

    private function login(string $login): void
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['login' => $login]);

        if ($user === null) {
            $user = (new User())->setLogin($login)->setName("Name of $login")->setPassword('unused');
            $this->em->persist($user);
            $this->em->flush();
        }

        $this->client->loginUser($user);
    }

    private function createNote(): int
    {
        $this->client->jsonRequest('POST', '/api/note/create', ['title' => 'Plan', 'content' => self::CONTENT]);
        self::assertResponseStatusCodeSame(201);

        return (int) $this->json()['note'];
    }

    /**
     * @return array<string, mixed>
     */
    private function printData(): array
    {
        return json_decode($this->client->getCrawler()->filter('#note-print')->text(), true);
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
