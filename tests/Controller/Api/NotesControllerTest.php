<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class NotesControllerTest extends WebTestCase
{
    public function testEditCreatesRevisionOnlyWhenContentChanges(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $this->purge($em);

        $client->loginUser($this->createUser($em, 'notes-test'));

        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Subject', 'content' => 'First']);
        self::assertResponseStatusCodeSame(201);
        $id = json_decode($client->getResponse()->getContent(), true)['note'];
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'Subject', 'content' => 'First']);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $client->jsonRequest('PUT', "/api/note/$id/edit", ['title' => 'New title', 'content' => 'Second']);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $em->getRepository(NoteRevision::class)->count(['note' => $id]));

        $em->clear();
        $note = $em->find(Note::class, $id);
        self::assertSame('New title', $note->title);
        self::assertSame('Second', $note->content);
        self::assertSame(md5('Second'), $note->hash);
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
        $parentId = json_decode($client->getResponse()->getContent(), true)['note'];
        $client->jsonRequest('POST', '/api/note/create', ['title' => 'Child', 'content' => 'x', 'parentId' => (string) $parentId]);
        $childId = json_decode($client->getResponse()->getContent(), true)['note'];

        $client->jsonRequest('GET', '/api/note');

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['id' => (string) $parentId, 'title' => 'Parent', 'parentId' => null, 'aiAccess' => 'full'],
            ['id' => (string) $childId, 'title' => 'Child', 'parentId' => (string) $parentId, 'aiAccess' => 'full'],
        ], json_decode($client->getResponse()->getContent(), true));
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
        $user = (new User())->setLogin($username)->setName($username)->setPassword('unused');
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
