<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Attachment;
use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use App\Service\WelcomeNote;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;

final class WelcomeNoteTest extends KernelTestCase
{
    private const string LOGIN = 'welcome-note-test';

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        parent::tearDown();
    }

    public function testCreatesWelcomeNoteWithSyntaxSubNote(): void
    {
        $translator = static::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('pl');

        $user = (new User())->setLogin(self::LOGIN)->setName('Ala')->setPassword('unused');
        $this->em->persist($user);
        $welcome = static::getContainer()->get(WelcomeNote::class)->createFor($user);
        $this->em->flush();
        $this->em->clear();

        $notes = $this->em->getRepository(Note::class)->findBy(['user' => $user->getId()], ['id' => 'ASC']);
        self::assertCount(2, $notes);
        [$root, $syntax] = $notes;

        self::assertSame($welcome->id, $root->id);
        self::assertSame('N-1', $root->key());
        self::assertSame('N-2', $syntax->key());
        self::assertNull($root->parent);
        self::assertSame('Witaj w aplikacji Grafit', $root->title);
        self::assertStringStartsWith('# Witaj w aplikacji Grafit, Ala!', $root->content);

        self::assertSame($root->id, $syntax->parent?->id);
        self::assertSame('Składnia Markdown', $syntax->title);
        self::assertStringContainsString("| --- | :---: | ---: |\n", $syntax->content);
        self::assertStringContainsString("```php\nfunction greet", $syntax->content);
        self::assertStringContainsString('#[hidden](przyklad-123)(hasło Wi-Fi)', $syntax->content);
        self::assertSame($syntax->contentHash(), $syntax->hash);
        self::assertCount(1, $this->em->getRepository(NoteRevision::class)->findBy(['note' => $syntax->id]));

        $images = $this->em->getRepository(Attachment::class)->findBy(['user' => $user->getId()]);
        self::assertCount(1, $images);
        self::assertSame($syntax->id, $images[0]->note?->id);
        self::assertSame('image/png', $images[0]->mimeType);
        self::assertSame(2, substr_count($syntax->content, "](/attachments/{$images[0]->id})"));
        self::assertStringNotContainsString('{{', $syntax->content);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', self::LOGIN)->execute();
    }
}
