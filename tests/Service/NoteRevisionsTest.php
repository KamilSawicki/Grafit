<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\Share;
use App\Entity\User;
use App\Enum\ShareMode;
use App\Service\AuditAuthor;
use App\Service\NoteRevisions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class NoteRevisionsTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string LOGIN = 'note-revisions-test';

    private EntityManagerInterface $em;
    private AuditAuthor $auditAuthor;
    private NoteRevisions $revisions;

    protected function setUp(): void
    {
        self::mockTime('2026-12-16 10:00:00');
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->auditAuthor = static::getContainer()->get(AuditAuthor::class);
        $this->revisions = static::getContainer()->get(NoteRevisions::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        parent::tearDown();
    }

    public function testSaveBySameAuthorWithinFiveMinutesUpdatesLastVersion(): void
    {
        $note = $this->createNote('First');

        self::mockTime('+5 minutes');
        $this->save($note, 'Second', 'h1 {}');

        $revisions = $this->revisionsOf($note);
        self::assertCount(1, $revisions);
        self::assertSame('Second', $revisions[0]->content);
        self::assertSame('h1 {}', $revisions[0]->css);
        self::assertSame('2026-12-16 10:00:00', $revisions[0]->createdAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-16 10:05:00', $revisions[0]->updatedAt->format('Y-m-d H:i:s'));
        self::assertSame(['user', 'user'], [$revisions[0]->createdBy, $revisions[0]->updatedBy]);
    }

    public function testWindowIsCountedFromCreationOfLastVersion(): void
    {
        $note = $this->createNote('First');

        self::mockTime('+3 minutes');
        $this->save($note, 'Second');
        self::mockTime('+3 minutes');
        $this->save($note, 'Third');

        self::assertSame(['Second', 'Third'], array_column($this->revisionsOf($note), 'content'));
    }

    public function testSaveByAnotherAuthorCreatesNewVersion(): void
    {
        $note = $this->createNote('First');

        $this->save($note, 'By service', author: 'service-a');
        $this->save($note, 'By another service', author: 'service-b');
        $this->save($note, 'By assistant', author: AuditAuthor::assistant('model'));
        $this->save($note, 'By user');

        $revisions = $this->revisionsOf($note);
        self::assertSame(['First', 'By service', 'By another service', 'By assistant', 'By user'], array_column($revisions, 'content'));
        self::assertSame(['user', 'service-a', 'service-b', 'ai:model', 'user'], array_column($revisions, 'createdBy'));
    }

    public function testVersionPinnedByShareIsNotUpdated(): void
    {
        $note = $this->createNote('First');
        $share = new Share();
        $share->token = str_repeat('a', 43);
        $share->note = $note;
        $share->revision = $this->revisionsOf($note)[0];
        $share->mode = ShareMode::Full;
        $share->createdAt = new \DateTimeImmutable();
        $this->em->persist($share);
        $this->em->flush();

        $this->save($note, 'Second');

        self::assertSame(['First', 'Second'], array_column($this->revisionsOf($note), 'content'));
    }

    private function createNote(string $content): Note
    {
        $user = (new User())->setLogin(self::LOGIN)->setName('Test')->setPassword('unused');
        $this->em->persist($user);

        $note = new Note();
        $note->user = $user;
        $note->title = 'Plan';

        $this->save($note, $content);

        return $note;
    }

    private function save(Note $note, string $content, string $css = '', string $author = 'user'): void
    {
        $this->auditAuthor->actingAs($author, function () use ($note, $content, $css): void {
            $note->content = $content;
            $note->css = $css;
            $note->hash = $note->contentHash();
            $this->em->persist($note);
            $this->revisions->record($note);
            $this->em->flush();
        });
    }

    /**
     * @return list<NoteRevision>
     */
    private function revisionsOf(Note $note): array
    {
        return $this->em->getRepository(NoteRevision::class)->findBy(['note' => $note], ['id' => 'ASC']);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', self::LOGIN)->execute();
    }
}
