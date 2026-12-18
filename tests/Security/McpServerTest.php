<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use App\Service\Anonymizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class McpServerTest extends WebTestCase
{
    use OAuthFlowTrait;

    private const array LOGINS = ['mcp-owner', 'mcp-other'];

    private EntityManagerInterface $em;
    private ?string $accessToken = null;
    private ?string $sessionId = null;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        parent::tearDown();
    }

    public function testRequiresAccessToken(): void
    {
        $this->createUser('mcp-owner');
        $this->browser->request('POST', '/mcp', [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"');

        $this->call('tools/list', token: 'invalid');
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"');
    }

    public function testSessionLoginDoesNotGrantAccess(): void
    {
        $this->createUser('mcp-owner', 'secret');
        $this->browser->request('GET', '/login');
        $this->browser->submitForm('Sign in', ['_username' => 'mcp-owner', '_password' => 'secret']);
        $this->browser->request('GET', '/api/me');
        self::assertResponseIsSuccessful();

        $this->browser->request('POST', '/mcp', [], [], ['CONTENT_TYPE' => 'application/json'], '{}');

        self::assertResponseStatusCodeSame(401);
    }

    public function testListsToolsAfterHandshake(): void
    {
        $this->connect($this->createUser('mcp-owner'));

        $tools = $this->call('tools/list')['result']['tools'];

        self::assertSame(['add_task', 'append_to_note', 'create_note', 'list_notes', 'read_note', 'replace_in_note', 'search_notes', 'set_task_done', 'update_note'], $this->sorted(array_column($tools, 'name')));
        foreach ($tools as $tool) {
            self::assertSame(!\in_array($tool['name'], ['add_task', 'append_to_note', 'create_note', 'replace_in_note', 'set_task_done', 'update_note'], true), $tool['annotations']['readOnlyHint']);
        }
    }

    public function testToolsShowOnlyNotesAvailableToAi(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $parent = $this->createNote('Projects', "Plan\n\nPassword: #[hidden](s3cr3t)(router password)");
        $this->createNote('Read only', 'Visible but read-only', parentId: $parent, aiAccess: 'read');
        $this->createNote('Diary', 'Private thoughts about the plan', aiAccess: 'deny');
        $this->browser->loginUser($this->createUser('mcp-other'));
        $this->createNote('Foreign', 'Another plan');

        $this->connect($owner);

        self::assertSame([
            ['key' => 'N-1', 'type' => 'note', 'title' => 'Projects', 'parent' => null, 'access' => 'full'],
            ['key' => 'N-2', 'type' => 'note', 'title' => 'Read only', 'parent' => 'N-1', 'access' => 'read'],
        ], $this->tool('list_notes')['notes']);

        $note = $this->tool('read_note', ['key' => 'N-1']);
        $placeholder = static::getContainer()->get(Anonymizer::class)->anonymize('#[hidden](s3cr3t)(router password)')->content;
        self::assertSame("Plan\n\nPassword: $placeholder", $note['content']);
        self::assertSame([$placeholder => 'router password'], $note['hidden']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $placeholder);
        self::assertNotSame(md5('#[hidden](s3cr3t)(router password)'), $placeholder);
        self::assertSame(['N-2'], $note['children']);
        self::assertStringNotContainsString('s3cr3t', json_encode($this->call('tools/call', ['name' => 'read_note', 'arguments' => ['key' => 'N-1']])));

        self::assertSame(['N-1'], array_column($this->tool('search_notes', ['query' => 'PLAN'])['notes'], 'key'));
        self::assertSame([], $this->tool('search_notes', ['query' => 's3cr3t'])['notes']);

        foreach (['N-3', 'N-99'] as $key) {
            $result = $this->call('tools/call', ['name' => 'read_note', 'arguments' => ['key' => $key]])['result'];
            self::assertTrue($result['isError']);
            self::assertSame("Note $key does not exist or is not available to the AI agent.", $result['content'][0]['text']);
        }
    }

    public function testUpdatesNoteKeepingHiddenValues(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $id = $this->createNote('Router', "Password: #[hidden](s3cr3t)(router password)\nPIN: #[hidden](1234)(card PIN)");
        $client = $this->connect($owner);

        $read = $this->tool('read_note', ['key' => 'N-1']);
        [$password, $pin] = array_keys($read['hidden']);
        self::assertSame(1, $read['version']);

        $updated = $this->tool('update_note', ['key' => 'N-1', 'title' => '  Home router ', 'content' => "# Router\n\nPassword: $password\nWi-Fi: #[hidden](wifi-pass)(Wi-Fi password)", 'version' => 1]);
        self::assertSame(2, $updated['version']);

        $stale = $this->call('tools/call', ['name' => 'update_note', 'arguments' => ['key' => 'N-1', 'content' => 'Stale', 'version' => 1]])['result'];
        self::assertTrue($stale['isError']);
        self::assertSame('Note N-1 has been changed in the meantime. Read it again and repeat the update.', $stale['content'][0]['text']);

        self::assertSame('Home router', $updated['title']);
        self::assertSame(['router password', 'Wi-Fi password'], array_values($updated['hidden']));
        self::assertArrayHasKey($password, $updated['hidden']);
        self::assertArrayNotHasKey($pin, $updated['hidden']);
        self::assertStringNotContainsString('wifi-pass', json_encode($updated));

        $this->em->clear();
        $note = $this->em->find(Note::class, $id);
        self::assertSame("# Router\n\nPassword: #[hidden](s3cr3t)(router password)\nWi-Fi: #[hidden](wifi-pass)(Wi-Fi password)", $note->content);
        self::assertSame(
            ["Password: #[hidden](s3cr3t)(router password)\nPIN: #[hidden](1234)(card PIN)", $note->content],
            array_column($this->em->getRepository(NoteRevision::class)->findBy(['note' => $note], ['id' => 'ASC']), 'content'),
        );

        self::assertSame($client, $note->updatedBy);

        $this->tool('update_note', ['key' => 'N-1', 'content' => $updated['content']]);
        $revisions = $this->em->getRepository(NoteRevision::class)->findBy(['note' => $note], ['id' => 'ASC']);
        self::assertSame(['mcp-owner', $client], array_column($revisions, 'createdBy'));
        self::assertSame($note->content, end($revisions)->content);

        $this->browser->loginUser($owner);
        $this->browser->jsonRequest('GET', "/api/note/$id");
        $versions = json_decode((string) $this->browser->getResponse()->getContent(), true)['versions'];
        self::assertSame(['Claude', 'Name of mcp-owner'], array_column($versions, 'authorName'));
    }

    public function testCreatesNotes(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $this->createNote('Projects', 'Plan');
        $client = $this->connect($owner);

        $created = $this->tool('create_note', ['title' => ' Router ', 'content' => 'Password: #[hidden](s3cr3t)(router password)']);
        self::assertSame('N-2', $created['key']);
        self::assertSame('Router', $created['title']);
        self::assertNull($created['parent']);
        self::assertSame('full', $created['access']);
        self::assertSame(['router password'], array_values($created['hidden']));
        self::assertStringNotContainsString('s3cr3t', json_encode($created));

        $child = $this->tool('create_note', ['title' => 'Milestones', 'parent' => 'N-1']);
        self::assertSame(['key' => 'N-3', 'title' => 'Milestones', 'parent' => 'N-1', 'access' => 'full'], array_intersect_key($child, array_flip(['key', 'title', 'parent', 'access'])));
        self::assertSame('', $child['content']);
        self::assertSame(['N-3'], $this->tool('read_note', ['key' => 'N-1'])['children']);

        $this->em->clear();
        $note = $this->em->getRepository(Note::class)->findOneBy(['user' => $owner->getId(), 'number' => 2]);
        self::assertSame('Password: #[hidden](s3cr3t)(router password)', $note->content);
        self::assertSame($client, $note->createdBy);
        $revisions = $this->em->getRepository(NoteRevision::class)->findBy(['note' => $note]);
        self::assertSame([$note->content], array_column($revisions, 'content'));
        self::assertSame([$client], array_column($revisions, 'createdBy'));
    }

    public function testCopiesHiddenValuesFromSourceNotes(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $this->createNote('Router', 'Password: #[hidden](s3cr3t)(router password)', aiAccess: 'read');
        $this->createNote('Card', 'PIN: #[hidden](1234)(card PIN)');
        $this->createNote('Vault', 'Key: #[hidden](vault-key)(vault key)', aiAccess: 'deny');
        $this->connect($owner);
        [$password] = array_keys($this->tool('read_note', ['key' => 'N-1'])['hidden']);
        [$pin] = array_keys($this->tool('read_note', ['key' => 'N-2'])['hidden']);

        $created = $this->tool('create_note', ['title' => 'Home', 'content' => "Router: $password", 'sources' => ['N-1']]);
        self::assertSame([$password => 'router password'], $created['hidden']);

        $this->tool('append_to_note', ['key' => 'N-4', 'text' => "PIN: $pin", 'sources' => ['N-2']]);
        $this->tool('replace_in_note', ['key' => 'N-4', 'find' => 'PIN', 'replace' => "Old PIN $pin, PIN", 'sources' => ['N-2', 'N-2']]);
        $this->tool('update_note', ['key' => 'N-2', 'content' => "PIN: $pin\nRouter: $password", 'sources' => ['N-1']]);

        $error = $this->call('tools/call', ['name' => 'create_note', 'arguments' => ['title' => 'Leak', 'content' => 'x', 'sources' => ['N-3']]])['result'];
        self::assertTrue($error['isError']);
        self::assertSame('Source note N-3 does not exist or is not available to the AI agent.', $error['content'][0]['text']);

        $stale = static::getContainer()->get(Anonymizer::class)->anonymize('#[hidden](0000)(card PIN)')->content;
        $unsourced = 'Placeholder %s has no source. List the note it comes from in "sources"; a placeholder of sensitive data that has been changed or deleted cannot be used.';
        foreach ([
            ['create_note', ['title' => 'Copy', 'content' => "PIN: $pin"]],
            ['update_note', ['key' => 'N-4', 'content' => "PIN: $pin, $stale", 'sources' => ['N-2']]],
            ['append_to_note', ['key' => 'N-4', 'text' => "Again $stale", 'sources' => ['N-2']]],
            ['replace_in_note', ['key' => 'N-4', 'find' => 'Router', 'replace' => "PIN $stale"]],
        ] as [$name, $arguments]) {
            $error = $this->call('tools/call', ['name' => $name, 'arguments' => $arguments])['result'];
            self::assertTrue($error['isError'], $name);
            self::assertSame(\sprintf($unsourced, $name === 'create_note' ? $pin : $stale), $error['content'][0]['text'], $name);
        }

        $this->em->clear();
        $notes = $this->em->getRepository(Note::class)->findBy(['user' => $owner->getId()], ['number' => 'ASC']);
        self::assertSame([
            'Password: #[hidden](s3cr3t)(router password)',
            "PIN: #[hidden](1234)(card PIN)\nRouter: #[hidden](s3cr3t)(router password)",
            'Key: #[hidden](vault-key)(vault key)',
            "Router: #[hidden](s3cr3t)(router password)\nOld PIN #[hidden](1234)(card PIN), PIN: #[hidden](1234)(card PIN)",
        ], array_column($notes, 'content'));
    }

    public function testKeepsHashesAlreadyInTheNote(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $hash = md5('release.tar.gz');
        $this->createNote('Release', "Checksum: $hash");
        $this->connect($owner);

        $this->tool('append_to_note', ['key' => 'N-1', 'text' => "Verified: $hash"]);

        $error = $this->call('tools/call', ['name' => 'append_to_note', 'arguments' => ['key' => 'N-1', 'text' => md5('other')]])['result'];
        self::assertTrue($error['isError']);
        $this->em->clear();
        self::assertSame("Checksum: $hash\nVerified: $hash", $this->em->getRepository(Note::class)->findOneBy(['user' => $owner->getId()])->content);
    }

    public function testManagesTasksOfTodoLists(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $id = $this->createNote('Shopping', "- [ ]{1} Bread\n  - [ ]{2} Rolls", type: 'todo');
        $this->createNote('Plan', 'Steps');
        $this->connect($owner);

        self::assertSame(['T-1', 'N-2'], array_column($this->tool('list_notes')['notes'], 'key'));
        self::assertSame(['todo', 'note'], array_column($this->tool('list_notes')['notes'], 'type'));
        self::assertSame('Shopping', $this->tool('read_note', ['key' => 'T-1'])['title']);

        self::assertSame(['task' => 'T-1-3', 'key' => 'T-1', 'title' => 'Shopping', 'version' => 2], $this->tool('add_task', ['key' => 'T-1', 'text' => ' Milk ']));
        self::assertSame('T-1-4', $this->tool('add_task', ['key' => 'T-1', 'text' => 'Eggs', 'done' => true])['task']);
        self::assertSame(['task' => 'T-1-2', 'key' => 'T-1', 'title' => 'Shopping', 'version' => 4], $this->tool('set_task_done', ['task' => 'T-1-2']));
        $this->tool('set_task_done', ['task' => 'T-1-4', 'done' => false]);

        $this->em->clear();
        $note = $this->em->find(Note::class, $id);
        self::assertSame("- [ ]{1} Bread\n  - [x]{2} Rolls\n- [ ]{3} Milk\n- [ ]{4} Eggs", $note->content);
        self::assertSame(4, $note->lastTask());

        $errors = [
            ['read_note', 'Note N-1 does not exist or is not available to the AI agent.', ['key' => 'N-1']],
            ['add_task', 'Note T-2 does not exist or is not available to the AI agent.', ['key' => 'T-2', 'text' => 'Milk']],
            ['add_task', 'Provide the text of the task in one line.', ['key' => 'T-1', 'text' => "Milk\nEggs"]],
            ['set_task_done', 'Task T-1-9 does not exist.', ['task' => 'T-1-9']],
            ['update_note', 'Task number {1} would occur more than once. Keep the {n} markers unchanged and add tasks with add_task.', ['key' => 'T-1', 'content' => "- [ ]{1} Bread\n- [ ]{1} Butter"]],
            ['replace_in_note', 'Task number {7} has not been assigned. Do not add {n} markers yourself; add tasks with add_task.', ['key' => 'T-1', 'find' => '{3} Milk', 'replace' => "{3} Milk\n- [ ]{7} Butter"]],
            ['create_note', 'Task number {1} has not been assigned. Do not add {n} markers yourself; add tasks with add_task.', ['title' => 'Trip', 'type' => 'todo', 'content' => '- [ ]{1} Tickets']],
        ];
        foreach ($errors as [$tool, $message, $arguments]) {
            $result = $this->call('tools/call', ['name' => $tool, 'arguments' => $arguments])['result'];
            self::assertTrue($result['isError'], $tool);
            self::assertSame($message, $result['content'][0]['text']);
        }

        $this->tool('update_note', ['key' => 'T-1', 'content' => "- [x]{1} Bread\n- [ ]{3} Milk"]);
        $this->tool('replace_in_note', ['key' => 'T-1', 'find' => 'Milk', 'replace' => 'Oat milk']);

        $created = $this->tool('create_note', ['title' => 'Trip', 'type' => 'todo', 'parent' => 'T-1']);
        self::assertSame(['key' => 'T-3', 'type' => 'todo', 'parent' => 'T-1'], array_intersect_key($created, array_flip(['key', 'type', 'parent'])));
        self::assertSame('T-3-1', $this->tool('add_task', ['key' => 'T-3', 'text' => 'Tickets'])['task']);

        $this->em->clear();
        self::assertSame("- [x]{1} Bread\n- [ ]{3} Oat milk", $this->em->find(Note::class, $id)->content);
    }

    public function testRejectsInvalidNewNotes(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $this->createNote('Read only', 'Keep me', aiAccess: 'read');
        $this->createNote('Diary', 'Private', aiAccess: 'deny');
        $this->connect($owner);

        $errors = [
            'Note N-1 is read-only for the AI agent.' => ['title' => 'Child', 'parent' => 'N-1'],
            'Note N-2 does not exist or is not available to the AI agent.' => ['title' => 'Child', 'parent' => 'N-2'],
            'The title must have between 1 and 255 characters.' => ['title' => '   '],
        ];
        foreach ($errors as $message => $arguments) {
            $result = $this->call('tools/call', ['name' => 'create_note', 'arguments' => $arguments])['result'];
            self::assertTrue($result['isError']);
            self::assertSame($message, $result['content'][0]['text']);
        }

        $this->em->clear();
        self::assertCount(2, $this->em->getRepository(Note::class)->findBy(['user' => $owner->getId()]));
    }

    public function testRejectsUpdatesOfUnavailableNotes(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $this->createNote('Read only', 'Keep me', aiAccess: 'read');
        $this->createNote('Diary', 'Private', aiAccess: 'deny');
        $this->createNote('Plan', 'Steps');
        $this->connect($owner);

        $errors = [
            'Note N-1 is read-only for the AI agent.' => ['key' => 'N-1', 'content' => 'Changed'],
            'Note N-2 does not exist or is not available to the AI agent.' => ['key' => 'N-2', 'content' => 'Changed'],
            'Provide a new title, new content or both.' => ['key' => 'N-3'],
        ];
        foreach ($errors as $message => $arguments) {
            $result = $this->call('tools/call', ['name' => 'update_note', 'arguments' => $arguments])['result'];
            self::assertTrue($result['isError']);
            self::assertSame($message, $result['content'][0]['text']);
        }

        $this->em->clear();
        self::assertSame(['Keep me', 'Private', 'Steps'], array_column($this->em->getRepository(Note::class)->findBy(['user' => $owner->getId()], ['number' => 'ASC']), 'content'));
    }

    public function testAppendsAndReplacesFragmentsKeepingHiddenValues(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $id = $this->createNote('Router', "Password: #[hidden](s3cr3t)(router password)\nPIN: #[hidden](1234)(card PIN)");
        $client = $this->connect($owner);
        [$password, $pin] = array_keys($this->tool('read_note', ['key' => 'N-1'])['hidden']);

        $appended = $this->tool('append_to_note', ['key' => 'N-1', 'text' => "Old PIN: $pin\nWi-Fi: #[hidden](wifi-pass)(Wi-Fi password)", 'version' => 1]);
        self::assertSame(['key' => 'N-1', 'title' => 'Router', 'version' => 2], $appended);

        $replaced = $this->tool('replace_in_note', ['key' => 'N-1', 'find' => "Password: $password\n", 'replace' => "Admin password: $password\n", 'version' => 2]);
        self::assertSame(3, $replaced['version']);
        $this->tool('replace_in_note', ['key' => 'N-1', 'find' => "PIN: $pin\nOld ", 'replace' => '']);

        $this->em->clear();
        $note = $this->em->find(Note::class, $id);
        self::assertSame("Admin password: #[hidden](s3cr3t)(router password)\nPIN: #[hidden](1234)(card PIN)\nWi-Fi: #[hidden](wifi-pass)(Wi-Fi password)", $note->content);
        self::assertSame(4, $note->version);
        $revisions = $this->em->getRepository(NoteRevision::class)->findBy(['note' => $note], ['id' => 'ASC']);
        self::assertCount(2, $revisions);
        self::assertSame($note->content, end($revisions)->content);
        self::assertSame($client, $note->updatedBy);

        $this->tool('update_note', ['key' => 'N-1', 'content' => '']);
        $this->tool('append_to_note', ['key' => 'N-1', 'text' => '- first']);
        $this->tool('append_to_note', ['key' => 'N-1', 'text' => '- second']);
        $this->em->clear();
        self::assertSame("- first\n- second", $this->em->find(Note::class, $id)->content);
    }

    public function testRejectsInvalidFragmentEdits(): void
    {
        $owner = $this->createUser('mcp-owner');
        $this->browser->loginUser($owner);
        $this->createNote('Read only', 'Keep me', aiAccess: 'read');
        $this->createNote('Diary', 'Private', aiAccess: 'deny');
        $this->createNote('Plan', "- milk\n- bread\n- milk\nPIN: #[hidden](1234)(card PIN)");
        $this->connect($owner);

        $errors = [
            ['append_to_note', 'Note N-1 is read-only for the AI agent.', ['key' => 'N-1', 'text' => 'More']],
            ['replace_in_note', 'Note N-1 is read-only for the AI agent.', ['key' => 'N-1', 'find' => 'Keep', 'replace' => 'Drop']],
            ['append_to_note', 'Note N-2 does not exist or is not available to the AI agent.', ['key' => 'N-2', 'text' => 'More']],
            ['replace_in_note', 'Note N-2 does not exist or is not available to the AI agent.', ['key' => 'N-2', 'find' => 'Private', 'replace' => 'Public']],
            ['append_to_note', 'Note N-3 has been changed in the meantime. Read it again and repeat the update.', ['key' => 'N-3', 'text' => 'More', 'version' => 7]],
            ['replace_in_note', 'Note N-3 has been changed in the meantime. Read it again and repeat the update.', ['key' => 'N-3', 'find' => 'bread', 'replace' => 'rolls', 'version' => 7]],
            ['replace_in_note', 'The fragment does not occur in note N-3. Read the note and copy the fragment exactly.', ['key' => 'N-3', 'find' => 'butter', 'replace' => 'jam']],
            ['replace_in_note', 'The fragment does not occur in note N-3. Read the note and copy the fragment exactly.', ['key' => 'N-3', 'find' => '1234', 'replace' => '0000']],
            ['replace_in_note', 'The fragment occurs 2 times in note N-3. Add surrounding text to make it unique.', ['key' => 'N-3', 'find' => '- milk', 'replace' => '- oat milk']],
        ];
        foreach ($errors as [$tool, $message, $arguments]) {
            $result = $this->call('tools/call', ['name' => $tool, 'arguments' => $arguments])['result'];
            self::assertTrue($result['isError'], $message);
            self::assertSame($message, $result['content'][0]['text']);
        }

        $this->em->clear();
        $notes = $this->em->getRepository(Note::class)->findBy(['user' => $owner->getId()], ['number' => 'ASC']);
        self::assertSame(['Keep me', 'Private', "- milk\n- bread\n- milk\nPIN: #[hidden](1234)(card PIN)"], array_column($notes, 'content'));
        self::assertSame([1, 1, 1], array_column($notes, 'version'));
    }

    public function testRevokedAccessTokenIsRejected(): void
    {
        $user = $this->createUser('mcp-owner');
        $client = $this->connect($user);

        $this->browser->loginUser($user);
        $this->browser->jsonRequest('POST', "/api/oauth-client/$client/revoke");
        self::assertResponseStatusCodeSame(204);
        $this->browser->getCookieJar()->clear();

        $this->call('tools/list');
        self::assertResponseStatusCodeSame(401);
    }

    private function connect(User $user): string
    {
        [$client, $secret] = $this->registerClient($user);
        $this->accessToken = $this->obtainTokens($user, $client, $secret)['access_token'];
        $this->browser->getCookieJar()->clear();

        $this->call('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1.0']]);
        self::assertResponseIsSuccessful();
        $this->sessionId = $this->browser->getResponse()->headers->get('Mcp-Session-Id');
        $this->call('notifications/initialized');

        return $client;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function tool(string $name, array $arguments = []): array
    {
        $result = $this->call('tools/call', ['name' => $name, 'arguments' => (object) $arguments])['result'];
        self::assertFalse($result['isError'] ?? false, json_encode($result));

        return json_decode($result['content'][0]['text'], true);
    }

    /**
     * @param array<string, mixed>|null $params
     *
     * @return array<string, mixed>
     */
    private function call(string $method, ?array $params = null, ?string $token = null): array
    {
        $message = ['jsonrpc' => '2.0', 'method' => $method];
        if (!str_starts_with($method, 'notifications/')) {
            $message['id'] = random_int(1, 1_000_000);
        }
        if ($params !== null) {
            $message['params'] = $params;
        }

        $this->browser->request('POST', '/mcp', [], [], array_filter([
            'HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->accessToken),
            'HTTP_MCP_SESSION_ID' => $this->sessionId,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
        ]), json_encode($message));

        return json_decode((string) $this->browser->getResponse()->getContent(), true) ?? [];
    }

    private function createNote(string $title, string $content, ?int $parentId = null, string $aiAccess = 'full', string $type = 'note'): int
    {
        $this->browser->jsonRequest('POST', '/api/note/create', ['title' => $title, 'content' => $content, 'parentId' => $parentId === null ? null : (string) $parentId, 'aiAccess' => $aiAccess, 'type' => $type]);
        self::assertResponseStatusCodeSame(201);

        return json_decode((string) $this->browser->getResponse()->getContent(), true)['note'];
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
