<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\UriSigner;

final class PrintControllerTest extends WebTestCase
{
    private const string CONTENT = "# Plan\n\nPIN: #[hidden](1234)(bank card) and #[hidden](secret)(password).";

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

    public function testRequiresValidSignature(): void
    {
        $id = $this->createNote();

        $this->client->request('GET', "/print/note/$id");
        self::assertResponseStatusCodeSame(404);

        $signed = $this->sign("/print/note/$id?anonymous=0");
        $this->client->request('GET', str_replace('anonymous=0', 'anonymous=1', $signed));
        self::assertResponseStatusCodeSame(404);
    }

    public function testRendersFullNote(): void
    {
        $id = $this->createNote();

        $this->client->request('GET', $this->sign("/print/note/$id?anonymous=0"));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[data-theme="light"]');
        self::assertSelectorTextContains('title', 'Plan for Friday');
        self::assertSelectorTextContains('.print__header', 'Name of print-owner');
        self::assertSame(self::CONTENT, $this->printData()['content']);
        self::assertFalse($this->printData()['anonymous']);
        self::assertSame('h1 { color: red; }', $this->printData()['css'][2]);
        self::assertStringContainsString("default-src 'none'", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function testRendersCensoredNoteWithoutAuthor(): void
    {
        $id = $this->createNote();

        $this->client->request('GET', $this->sign("/print/note/$id?anonymous=1"));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.print__header');
        self::assertSame("# Plan\n\nPIN: #[hidden]()(bank card) and #[hidden]()(password).", $this->printData()['content']);
        self::assertTrue($this->printData()['anonymous']);
        self::assertStringNotContainsString('1234', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('print-owner', (string) $this->client->getResponse()->getContent());
    }

    private function createNote(): int
    {
        $user = (new User())->setLogin('print-owner')->setName('Name of print-owner')->setPassword('unused');
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->jsonRequest('POST', '/api/note/create', ['title' => 'Plan for Friday', 'content' => self::CONTENT]);
        self::assertResponseStatusCodeSame(201);
        $id = json_decode((string) $this->client->getResponse()->getContent(), true)['note'];

        $this->client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Plan for Friday', 'content' => self::CONTENT, 'css' => 'h1 { color: red; }']);
        self::assertResponseIsSuccessful();
        $this->client->getCookieJar()->clear();

        return (int) $id;
    }

    private function sign(string $path): string
    {
        return static::getContainer()->get(UriSigner::class)->sign('http://localhost'.$path, new \DateInterval('PT1M'));
    }

    /**
     * @return array{anonymous: bool, content: string, css: list<string>}
     */
    private function printData(): array
    {
        return json_decode($this->client->getCrawler()->filter('#note-print')->text(), true);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', 'print-owner')->execute();
    }
}
