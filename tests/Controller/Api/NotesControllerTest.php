<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use App\Enum\AiAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class NotesControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    public function testEditCreatesRevisionOnlyWhenContentOrCssChanges(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $this->purge($em);

        $client->loginUser($this->createUser($em, 'notes-test'));

        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Subject', 'content' => 'First']);
        self::assertResponseStatusCodeSame(201);
        $id = json_decode((string) $client->getResponse()->getContent(), true)['note'];
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Subject', 'content' => 'First']);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'New title', 'content' => 'First']);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        self::mockTime('+6 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'New title', 'content' => 'Second']);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        self::mockTime('+6 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'New title', 'content' => 'Second', 'css' => 'h1 { color: red; }']);
        self::assertResponseIsSuccessful();
        self::assertSame(3, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $em->clear();
        $note = $em->find(Note::class, $id);
        self::assertSame('New title', $note->title);
        self::assertSame('Second', $note->content);
        self::assertSame('h1 { color: red; }', $note->css);
        self::assertSame(md5((string) json_encode(['Second', 'h1 { color: red; }'])), $note->hash);
    }

    public function testEditsWithinFiveMinutesUpdateLastVersion(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        self::mockTime('2026-12-16 10:00:00');
        $id = $this->createNote($client, 'Plan', content: 'First');
        self::mockTime('+4 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Plan', 'content' => 'Second']);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('GET', "/api/note/$id");
        $versions = json_decode((string) $client->getResponse()->getContent(), true)['versions'];
        self::assertSame(['Second'], array_column($versions, 'content'));
        self::assertSame('2026-12-16T10:04:00+00:00', $versions[0]['updatedAt']);

        self::mockTime('+2 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Plan', 'content' => 'Third']);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('GET', "/api/note/$id");
        $versions = json_decode((string) $client->getResponse()->getContent(), true)['versions'];
        self::assertSame(['Third', 'Second'], array_column($versions, 'content'));
    }

    public function testTodoListKeepsTaskCounterThatNeverDecreases(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Shopping', 'content' => '', 'type' => 'todo']);
        self::assertResponseStatusCodeSame(201);
        $created = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('todo', $created['type']);
        $id = $created['note'];

        self::assertSame(['todo', 0], $this->typeAndLastTask($client, $id));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Shopping', 'content' => "- [ ]{1} Bread\n- [x]{2} Milk", 'lastTask' => 3]);
        self::assertResponseIsSuccessful();
        self::assertSame(['todo', 3], $this->typeAndLastTask($client, $id));

        $client->jsonRequest('PUT', "/api/note/$id/autosave", ['content' => "- [ ]{1} Bread\n- [ ]{5} Eggs"]);
        self::assertResponseIsSuccessful();
        self::assertSame(['todo', 5], $this->typeAndLastTask($client, $id));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Shopping', 'content' => '- [ ]{1} Bread', 'lastTask' => 1]);
        self::assertResponseIsSuccessful();
        self::assertSame(['todo', 5], $this->typeAndLastTask($client, $id));

        $em->clear();
        self::assertSame('T-1', $em->find(Note::class, $id)->key());

        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Plan', 'content' => '', 'type' => 'list']);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Shopping', 'content' => '', 'lastTask' => -1]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testListReturnsOnlyOwnNotes(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $this->purge($em);

        $client->loginUser($this->createUser($em, 'notes-other'));
        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Foreign', 'content' => 'x']);

        $client->loginUser($this->createUser($em, 'notes-test'));
        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Parent', 'content' => 'x']);
        $parentId = json_decode((string) $client->getResponse()->getContent(), true)['note'];
        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Child', 'content' => 'x', 'parentId' => (string) $parentId]);
        $childId = json_decode((string) $client->getResponse()->getContent(), true)['note'];

        $client->jsonRequest('GET', '/api/note');

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['id' => (string) $parentId, 'number' => 1, 'type' => 'note', 'title' => 'Parent', 'parentId' => null, 'aiAccess' => 'full', 'version' => 1],
            ['id' => (string) $childId, 'number' => 2, 'type' => 'note', 'title' => 'Child', 'parentId' => (string) $parentId, 'aiAccess' => 'full', 'version' => 1],
        ], json_decode((string) $client->getResponse()->getContent(), true));
    }

    public function testListIsRevalidatedWithEtag(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));
        $id = $this->createNote($client, 'Plan');

        $client->jsonRequest('GET', '/api/note');
        $etag = $client->getResponse()->getEtag();
        self::assertNotNull($etag);
        self::assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-cache'));

        $client->request('GET', '/api/note', server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Renamed', 'content' => '']);
        $client->request('GET', '/api/note', server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseIsSuccessful();
        self::assertSame([['Renamed', 2]], array_map(static fn (array $note) => [$note['title'], $note['version']], json_decode((string) $client->getResponse()->getContent(), true)));
    }

    public function testSavesBasedOnStaleVersionAreRejected(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));
        $id = $this->createNote($client, 'Plan', content: 'First');
        self::assertSame(1, json_decode((string) $client->getResponse()->getContent(), true)['version']);

        self::mockTime('+6 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Plan', 'content' => 'Second', 'version' => 1]);
        self::assertResponseIsSuccessful();
        self::assertSame(2, json_decode((string) $client->getResponse()->getContent(), true)['version']);

        $client->jsonRequest('PUT', "/api/note/$id/autosave", ['content' => 'Stale draft', 'version' => 1]);
        self::assertResponseStatusCodeSame(409);
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Plan', 'content' => 'Stale', 'version' => 1]);
        self::assertResponseStatusCodeSame(409);

        $client->jsonRequest('PUT', "/api/note/$id/autosave", ['content' => 'Draft', 'version' => 2]);
        self::assertResponseIsSuccessful();
        self::assertSame(3, json_decode((string) $client->getResponse()->getContent(), true)['version']);

        $em->clear();
        $note = $em->find(Note::class, $id);
        self::assertSame('Draft', $note->content);
        self::assertSame(2, $em->getRepository(NoteRevision::class)->count(['note' => $id]));
    }

    public function testNumbersAreCountedPerUserAndNeverReused(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $this->purge($em);

        $client->loginUser($this->createUser($em, 'notes-test'));
        $first = $this->createNote($client, 'First');
        self::assertSame(1, json_decode((string) $client->getResponse()->getContent(), true)['number']);
        $second = $this->createNote($client, 'Second');
        self::assertSame(2, json_decode((string) $client->getResponse()->getContent(), true)['number']);

        $client->jsonRequest('DELETE', "/api/note/$second");
        self::assertResponseStatusCodeSame(204);

        $this->createNote($client, 'Third');
        self::assertSame(3, json_decode((string) $client->getResponse()->getContent(), true)['number']);

        $client->loginUser($this->createUser($em, 'notes-other'));
        $this->createNote($client, 'Foreign');
        self::assertSame(1, json_decode((string) $client->getResponse()->getContent(), true)['number']);

        $em->clear();
        self::assertSame('N-1', $em->find(Note::class, $first)->key());
    }

    public function testShowReturnsContentAndVersionsNewestFirst(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $id = $this->createNote($client, 'Title', content: 'First');
        self::mockTime('+6 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Title', 'content' => 'Second', 'css' => 'p {}']);

        $client->jsonRequest('GET', "/api/note/$id");

        self::assertResponseIsSuccessful();
        $note = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame((string) $id, $note['id']);
        self::assertSame('Title', $note['title']);
        self::assertSame('full', $note['aiAccess']);
        self::assertSame(2, $note['version']);
        self::assertSame('Name of notes-test', $note['updatedBy']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_RFC3339, $note['updatedAt']));
        self::assertSame('Second', $note['content']);
        self::assertSame('p {}', $note['css']);
        self::assertSame(['Second', 'First'], array_column($note['versions'], 'content'));
        self::assertSame(['p {}', ''], array_column($note['versions'], 'css'));
        self::assertSame('Name of notes-test', $note['versions'][0]['authorName']);
        self::assertIsString($note['versions'][0]['id']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_RFC3339, $note['versions'][0]['updatedAt']));
    }

    public function testMoveAndDelete(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $parent = $this->createNote($client, 'Parent');
        $child = $this->createNote($client, 'Child', $parent);
        $grandchild = $this->createNote($client, 'Grandchild', $child);

        $client->jsonRequest('PUT', "/api/note/$parent/move", ['parentId' => (string) $grandchild]);
        self::assertResponseStatusCodeSame(400);

        $client->jsonRequest('PUT', "/api/note/$child/move", ['parentId' => null]);
        self::assertResponseIsSuccessful();
        $em->clear();
        self::assertNull($em->find(Note::class, $child)->parent);

        $client->jsonRequest('DELETE', "/api/note/$child");
        self::assertResponseStatusCodeSame(204);
        $em->clear();
        self::assertNull($em->find(Note::class, $child));
        self::assertNull($em->find(Note::class, $grandchild));
        self::assertNotNull($em->find(Note::class, $parent));
        self::assertSame(0, $em->getRepository(NoteRevision::class)->count(['note' => [$child, $grandchild]]));
    }

    public function testAiAccessIsSavedWithoutRevision(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $client->jsonRequest('POST', '/api/note/create', ['title' => 'T', 'content' => 'C', 'aiAccess' => 'deny']);
        $id = json_decode((string) $client->getResponse()->getContent(), true)['note'];
        $client->jsonRequest('GET', '/api/note');
        self::assertSame('deny', json_decode((string) $client->getResponse()->getContent(), true)[0]['aiAccess']);

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'T', 'content' => 'C', 'aiAccess' => 'full']);
        self::assertResponseIsSuccessful();
        $em->clear();
        self::assertSame(AiAccess::Full, $em->find(Note::class, $id)->aiAccess);
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'T', 'content' => 'C', 'aiAccess' => 'read']);
        self::assertResponseIsSuccessful();
        $em->clear();
        self::assertSame(AiAccess::Read, $em->find(Note::class, $id)->aiAccess);

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'T', 'content' => 'C', 'aiAccess' => 'unknown']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAutosaveUpdatesContentWithoutRevision(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $id = $this->createNote($client, 'Title', content: 'First');

        $client->jsonRequest('PUT', "/api/note/$id/autosave", ['content' => 'Draft']);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('GET', "/api/note/$id");
        $note = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('Draft', $note['content']);
        self::assertTrue($note['autosave']);

        self::mockTime('+6 minutes');
        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Title', 'content' => 'Draft']);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('GET', "/api/note/$id");
        self::assertFalse(json_decode((string) $client->getResponse()->getContent(), true)['autosave']);
    }

    public function testRenameUpdatesOnlyTitleWithoutRevision(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $id = $this->createNote($client, 'Title', content: 'First');
        $client->jsonRequest('PUT', "/api/note/$id/autosave", ['content' => 'Draft', 'version' => 1]);

        $client->jsonRequest('PUT', "/api/note/$id/title", ['title' => 'Stale', 'version' => 1]);
        self::assertResponseStatusCodeSame(409);

        $client->jsonRequest('PUT', "/api/note/$id/title", ['title' => 'Renamed', 'version' => 2]);
        self::assertResponseIsSuccessful();
        self::assertSame(3, json_decode((string) $client->getResponse()->getContent(), true)['version']);

        $client->jsonRequest('GET', "/api/note/$id");
        $note = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('Renamed', $note['title']);
        self::assertSame('Draft', $note['content']);
        self::assertTrue($note['autosave']);
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));
    }

    public function testRelatedNotesAreLinkedBothWays(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);
        $client->loginUser($this->createUser($em, 'notes-test'));

        $first = $this->createNote($client, 'First');
        $second = $this->createNote($client, 'Second');
        $third = $this->createNote($client, 'Third');

        $client->jsonRequest('POST', "/api/note/$first/related", ['noteId' => (string) $first]);
        self::assertResponseStatusCodeSame(400);

        $client->jsonRequest('POST', "/api/note/$first/related", ['noteId' => (string) $second]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', "/api/note/$first/related", ['noteId' => (string) $second]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', "/api/note/$third/related", ['noteId' => (string) $first]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([(string) $second, (string) $third], $this->relatedIds($client, $first));
        self::assertSame([(string) $first], $this->relatedIds($client, $second));
        self::assertSame([(string) $first], $this->relatedIds($client, $third));

        $client->jsonRequest('DELETE', "/api/note/$second/related/$first");
        self::assertResponseStatusCodeSame(204);
        self::assertSame([(string) $third], $this->relatedIds($client, $first));
        self::assertSame([], $this->relatedIds($client, $second));

        $client->jsonRequest('DELETE', "/api/note/$third");
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->relatedIds($client, $first));
    }

    public function testForeignNotesAreNotFound(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);

        $client->loginUser($this->createUser($em, 'notes-other'));
        $foreign = $this->createNote($client, 'Foreign');
        $client->loginUser($this->createUser($em, 'notes-test'));
        $own = $this->createNote($client, 'Own');

        $requests = [
            ['GET', "/api/note/$foreign", null],
            ['PUT', "/api/note/$foreign/edit", ['title' => 'T', 'content' => 'C']],
            ['PUT', "/api/note/$foreign/move", ['parentId' => null]],
            ['DELETE', "/api/note/$foreign", null],
            ['PUT', "/api/note/$foreign/autosave", ['content' => 'C']],
            ['PUT', "/api/note/$foreign/title", ['title' => 'T']],
            ['PUT', "/api/note/$own/move", ['parentId' => (string) $foreign]],
            ['POST', '/api/note/create', ['title' => 'T', 'content' => 'C', 'parentId' => (string) $foreign]],
            ['POST', "/api/note/$foreign/related", ['noteId' => (string) $own]],
            ['POST', "/api/note/$own/related", ['noteId' => (string) $foreign]],
            ['DELETE', "/api/note/$own/related/$foreign", null],
        ];
        foreach ($requests as [$method, $uri, $body]) {
            $client->jsonRequest($method, $uri, $body ?? []);
            self::assertResponseStatusCodeSame(404, "$method $uri");
        }
    }

    /**
     * @return list<string>
     */
    /**
     * @return array{string, int}
     */
    private function typeAndLastTask(KernelBrowser $client, int $id): array
    {
        $client->jsonRequest('GET', "/api/note/$id");
        $note = json_decode((string) $client->getResponse()->getContent(), true);

        return [$note['type'], $note['lastTask']];
    }

    private function relatedIds(KernelBrowser $client, int $id): array
    {
        $client->jsonRequest('GET', "/api/note/$id");
        self::assertResponseIsSuccessful();

        return json_decode((string) $client->getResponse()->getContent(), true)['relatedIds'];
    }

    protected function tearDown(): void
    {
        $this->purge(static::getContainer()->get(EntityManagerInterface::class));
        parent::tearDown();
    }

    private function purge(EntityManagerInterface $em): void
    {
        $em->createQuery('DELETE FROM '.NoteRevision::class)->execute();
        $em->createQuery('DELETE FROM '.Note::class)->execute();
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:u)')->setParameter('u', ['notes-test', 'notes-other'])->execute();
    }

    private function createUser(EntityManagerInterface $em, string $username): User
    {
        $user = (new User())->setLogin($username)->setName("Name of $username")->setPassword('unused');
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function createNote(KernelBrowser $client, string $title, ?int $parentId = null, string $content = 'x'): int
    {
        $client->jsonRequest('POST', '/api/note/create', ['title' => $title, 'content' => $content, 'parentId' => $parentId === null ? null : (string) $parentId]);
        self::assertResponseStatusCodeSame(201);

        return json_decode((string) $client->getResponse()->getContent(), true)['note'];
    }
}
