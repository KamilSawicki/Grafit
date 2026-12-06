<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Attachment;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\UriSigner;

final class AttachmentsTest extends WebTestCase
{
    private const array LOGINS = ['attachments-owner', 'attachments-other'];
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    public function testUploadsImageAndServesItOnlyToOwner(): void
    {
        $owner = $this->login('attachments-owner');
        $noteId = $this->createNote();

        $this->upload($noteId, $this->file('diagram.png', $this->png()));
        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertSame('diagram.png', $data['filename']);
        self::assertSame("/attachments/{$data['id']}", $data['url']);

        $attachment = $this->em->find(Attachment::class, (int) $data['id']);
        self::assertSame('image/png', $attachment->mimeType);
        self::assertSame($owner->getId(), $attachment->user->getId());

        $url = (string) $data['url'];
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame($this->png(), $response->getContent());
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $this->client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => (string) $response->headers->get('ETag')]);
        self::assertResponseStatusCodeSame(304);

        $this->login('attachments-other');
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        $this->upload($noteId, $this->file('other.png', $this->png()));
        self::assertResponseStatusCodeSame(404);
    }

    public function testRejectsFilesThatAreNotAllowedImages(): void
    {
        $this->login('attachments-owner');
        $noteId = $this->createNote();

        $cases = [
            'text' => $this->file('notes.png', 'not an image'),
            'svg' => $this->file('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>'),
            'too large' => $this->file('large.png', $this->png().str_repeat("\0", 15_000_001)),
        ];

        foreach ($cases as $case => $file) {
            $this->upload($noteId, $file);
            self::assertResponseStatusCodeSame(422, $case);
            self::assertSame(['file'], array_column($this->json()['violations'], 'propertyPath'), $case);
        }

        self::assertSame(0, $this->em->getRepository(Attachment::class)->count([]));
    }

    public function testPrintPageGetsSignedUrlsOnlyForOwnAttachments(): void
    {
        $this->login('attachments-other');
        $foreignNote = $this->createNote();
        $this->upload($foreignNote, $this->file('foreign.png', $this->png()));
        $foreignId = $this->json()['id'];

        $this->login('attachments-owner');
        $noteId = $this->createNote();
        $this->upload($noteId, $this->file('own.png', $this->png()));
        $ownId = $this->json()['id'];
        $this->client->jsonRequest('PUT', "/api/note/$noteId/edit", ['title' => 'With images', 'content' => "![a](/attachments/$ownId) ![b](/attachments/$foreignId)"]);
        self::assertResponseIsSuccessful();
        $this->client->getCookieJar()->clear();

        $signer = static::getContainer()->get(UriSigner::class);
        $this->client->request('GET', $signer->sign("http://localhost/print/note/$noteId?anonymous=0", new \DateInterval('PT1M')));
        self::assertResponseIsSuccessful();
        $attachments = json_decode($this->client->getCrawler()->filter('#note-print')->text(), true)['attachments'];
        self::assertSame(["/attachments/$ownId"], array_keys($attachments));

        $this->client->request('GET', $attachments["/attachments/$ownId"]);
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));

        $this->client->request('GET', "/print/attachments/$ownId");
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingAccountRemovesAttachments(): void
    {
        $owner = $this->login('attachments-owner');
        $this->upload($this->createNote(), $this->file('photo.png', $this->png()));
        $id = (int) $this->json()['id'];

        $user = $this->em->find(User::class, $owner->getId());
        self::assertNotNull($user);
        $this->em->remove($user);
        $this->em->flush();
        $this->em->clear();

        self::assertNull($this->em->find(Attachment::class, $id));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM attachments_content WHERE attachment_id = ?', [$id]));
    }

    private function png(): string
    {
        return (string) base64_decode(self::PNG);
    }

    private function login(string $login): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['login' => $login]);

        if ($user === null) {
            $user = (new User())->setLogin($login)->setName("Name of $login")->setPassword('unused');
            $this->em->persist($user);
            $this->em->flush();
        }

        $this->client->loginUser($user);

        return $user;
    }

    private function createNote(): int
    {
        $this->client->jsonRequest('POST', '/api/note/create', ['title' => 'Note', 'content' => 'x']);
        self::assertResponseStatusCodeSame(201);

        return (int) $this->json()['note'];
    }

    private function upload(int $noteId, UploadedFile $file): void
    {
        $this->client->request('POST', "/api/note/$noteId/attachments", files: ['file' => $file], server: ['HTTP_ACCEPT' => 'application/json']);
    }

    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload-');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return new UploadedFile($path, $name, test: true);
    }

    /**
     * @return array<string, mixed>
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
