<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class NoteExportTest extends WebTestCase
{
    private const array LOGINS = ['export-owner', 'export-other'];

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

    public function testDownloadsPdfAndRemovesTemporaryFile(): void
    {
        $this->client->loginUser($this->createUser('export-owner'));
        $this->client->jsonRequest('POST', '/api/note/create', ['title' => 'Plan na piątek', 'content' => 'x']);
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['note'];

        foreach (['0', '1'] as $anonymous) {
            $this->client->request('GET', "/api/note/$id/export", ['anonymous' => $anonymous]);

            self::assertResponseIsSuccessful();
            $response = $this->client->getResponse();
            self::assertInstanceOf(BinaryFileResponse::class, $response);
            self::assertSame('attachment; filename=plan-na-piatek.pdf', $response->headers->get('Content-Disposition'));
            self::assertSame('application/pdf', $response->headers->get('Content-Type'));
            self::assertStringContainsString("/print/note/$id?", $this->client->getInternalResponse()->getContent());
            self::assertStringContainsString("anonymous=$anonymous", $this->client->getInternalResponse()->getContent());
            self::assertFileDoesNotExist($response->getFile()->getPathname());
        }
    }

    public function testOnlyOwnerExports(): void
    {
        $this->client->loginUser($this->createUser('export-owner'));
        $this->client->jsonRequest('POST', '/api/note/create', ['title' => 'Private', 'content' => 'x']);
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['note'];

        $this->client->loginUser($this->createUser('export-other'));
        $this->client->request('GET', "/api/note/$id/export");

        self::assertResponseStatusCodeSame(404);
    }

    private function createUser(string $login): User
    {
        $user = (new User())->setLogin($login)->setName("Name of $login")->setPassword('unused');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
