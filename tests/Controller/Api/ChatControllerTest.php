<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Ai\AiPlatformFactory;
use App\Entity\AiKey;
use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use App\Enum\AiProvider;
use App\Service\AiKeys;
use App\Tests\Double\FakeAiPlatformFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\Exception\TransportException;

final class ChatControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const array LOGINS = ['chat-owner', 'chat-other'];
    private const string CONTENT = "# Plan\n\nPIN: #[hidden](1234)(PIN karty)";

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
        FakeAiPlatformFactory::reset();
    }

    protected function tearDown(): void
    {
        $this->purge();
        FakeAiPlatformFactory::reset();
        parent::tearDown();
    }

    public function testAssistantEditsNoteWithToolsAndKeepsHistory(): void
    {
        $user = $this->login('chat-owner');
        $this->saveKey($user, AiProvider::Anthropic, 'claude-sonnet-5-5', 'sk-own-key');
        $noteId = $this->createNote('Plan', self::CONTENT);

        FakeAiPlatformFactory::$script = static function (array $input): ToolCallResult|string {
            $last = end($input['messages']);
            if ($last['role'] === 'tool') {
                return 'Dopisałem punkt.';
            }
            preg_match('/PIN: ([0-9a-f]{32})/', $input['messages'][0]['content'], $placeholder);

            return new ToolCallResult([new ToolCall('call-1', 'update_note', [
                'key' => 'N-1',
                'content' => "# Plan\n\nPIN: {$placeholder[1]}\n\n- Kupić mleko",
                'version' => 1,
            ])]);
        };

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => '  Dopisz mleko  ']);
        self::assertResponseIsSuccessful();
        $reply = $this->json();
        self::assertSame(['user', 'assistant'], array_column($reply['messages'], 'role'));
        self::assertSame(['Dopisz mleko', 'Dopisałem punkt.'], array_column($reply['messages'], 'content'));
        self::assertSame('claude-sonnet-5-5', $reply['messages'][1]['model']);

        $prompt = FakeAiPlatformFactory::$calls[0]['input']['messages'][0]['content'];
        self::assertSame('sk-own-key', FakeAiPlatformFactory::$calls[0]['apiKey']);
        self::assertStringContainsString('N-1 "Plan"', $prompt);
        self::assertStringNotContainsString('1234', $prompt);

        $this->em->clear();
        $note = $this->em->find(Note::class, $noteId);
        self::assertSame("# Plan\n\nPIN: #[hidden](1234)(PIN karty)\n\n- Kupić mleko", $note->content);
        self::assertSame(2, $note->version);
        $revisions = $this->em->getRepository(NoteRevision::class)->findBy(['note' => $note], ['id' => 'DESC']);
        self::assertSame('ai:claude-sonnet-5-5', $revisions[0]->createdBy);

        $this->client->jsonRequest('GET', "/api/note/$noteId");
        self::assertStringContainsString('claude-sonnet-5-5', $this->json()['versions'][0]['authorName']);

        FakeAiPlatformFactory::$script = static fn () => 'Druga odpowiedź';
        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Dzięki']);
        self::assertResponseIsSuccessful();
        $sent = array_slice(end(FakeAiPlatformFactory::$calls)['input']['messages'], 1);
        self::assertSame(
            [['user', 'Dopisz mleko'], ['assistant', 'Dopisałem punkt.'], ['user', 'Dzięki']],
            array_map(static fn (array $message) => [$message['role'], $message['content']], $sent),
        );

        $this->client->jsonRequest('GET', "/api/note/$noteId/chat");
        self::assertSame(['Dopisz mleko', 'Dopisałem punkt.', 'Dzięki', 'Druga odpowiedź'], array_column($this->json(), 'content'));

        $this->login('chat-other');
        $this->client->jsonRequest('GET', "/api/note/$noteId/chat");
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Hej']);
        self::assertResponseStatusCodeSame(404);

        $this->login('chat-owner');
        $this->client->jsonRequest('DELETE', "/api/note/$noteId/chat");
        self::assertResponseStatusCodeSame(204);
        $this->client->jsonRequest('GET', "/api/note/$noteId/chat");
        self::assertSame([], $this->json());
    }

    public function testAssistantAppendsToNoteWithoutSendingItWhole(): void
    {
        $user = $this->login('chat-owner');
        $this->saveKey($user, AiProvider::Gemini, 'gemini-3.5-flash', 'own-key');
        $noteId = $this->createNote('Plan', self::CONTENT);

        FakeAiPlatformFactory::$script = static function (array $input): ToolCallResult|string {
            $last = end($input['messages']);
            if ($last['role'] === 'tool') {
                return 'Dopisałem datę: '.$last['content'];
            }
            self::assertStringContainsString('append_to_note', $input['messages'][0]['content']);

            return new ToolCallResult([new ToolCall('call-1', 'append_to_note', ['key' => 'N-1', 'text' => '2026-12-14', 'version' => 1])]);
        };

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Dopisz datę na końcu']);
        self::assertResponseIsSuccessful();
        self::assertSame('Dopisałem datę: {"key":"N-1","title":"Plan","version":2}', $this->json()['messages'][1]['content']);
        self::assertCount(2, FakeAiPlatformFactory::$calls);

        $this->em->clear();
        self::assertSame(self::CONTENT."\n2026-12-14", $this->em->find(Note::class, $noteId)->content);
    }

    public function testToolsFollowAiAccessOfNotes(): void
    {
        $user = $this->login('chat-owner');
        $this->saveKey($user, AiProvider::Mistral, 'mistral-large-latest', 'mistral-key');
        $noteId = $this->createNote('Plan', 'Treść');
        $this->createNote('Read only', 'Tylko odczyt', 'read');
        $hiddenId = $this->createNote('Pamiętnik', 'Sekret', 'deny');

        FakeAiPlatformFactory::$script = static function (array $input): ToolCallResult|string {
            $last = end($input['messages']);
            if ($last['role'] === 'tool') {
                return 'Wynik: '.implode(' | ', array_column(array_filter($input['messages'], static fn (array $message) => $message['role'] === 'tool'), 'content'));
            }

            return new ToolCallResult([
                new ToolCall('call-1', 'list_notes', []),
                new ToolCall('call-2', 'update_note', ['key' => 'N-2', 'content' => 'Zmiana']),
                new ToolCall('call-3', 'read_note', ['key' => 'N-3']),
            ]);
        };

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Co mam?']);
        self::assertResponseIsSuccessful();
        $answer = $this->json()['messages'][1]['content'];
        self::assertStringContainsString('"key":"N-2"', $answer);
        self::assertStringNotContainsString('Pamiętnik', $answer);
        self::assertStringContainsString('Error: Note N-2 is read-only for the AI agent.', $answer);
        self::assertStringContainsString('Error: Note N-3 does not exist or is not available to the AI agent.', $answer);

        $this->client->jsonRequest('GET', "/api/note/$hiddenId/chat");
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('POST', "/api/note/$hiddenId/chat", ['message' => 'Co tu jest?']);
        self::assertResponseStatusCodeSame(404);
        self::assertCount(2, FakeAiPlatformFactory::$calls);
    }

    public function testSystemKeyIsUsedWithoutOwnKeyAndFailuresAreReported(): void
    {
        $this->login('chat-owner');
        $noteId = $this->createNote('Plan', 'Treść');

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Hej']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('no_key', $this->json()['error']);

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => '   ']);
        self::assertResponseStatusCodeSame(422);

        $this->saveKey(null, AiProvider::Gemini, 'gemini-3.5-flash', 'system-key');
        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Hej']);
        self::assertResponseIsSuccessful();
        self::assertSame(AiProvider::Gemini, FakeAiPlatformFactory::$calls[0]['provider']);
        self::assertSame('system-key', FakeAiPlatformFactory::$calls[0]['apiKey']);

        FakeAiPlatformFactory::$script = static fn () => throw new AuthenticationException('Invalid API key');
        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Jeszcze raz']);
        self::assertResponseStatusCodeSame(502);
        self::assertSame('invalid_key', $this->json()['error']);

        $this->client->jsonRequest('GET', "/api/note/$noteId/chat");
        self::assertSame(['Hej', 'OK'], array_column($this->json(), 'content'));
    }

    public function testSessionIsClosedWhileModelAnswers(): void
    {
        $user = $this->login('chat-owner');
        $this->saveKey($user, AiProvider::Gemini, 'gemini-3.5-flash', 'own-key');
        $noteId = $this->createNote('Plan', 'Treść');

        $sessionStarted = null;
        FakeAiPlatformFactory::$script = static function () use (&$sessionStarted): string {
            $sessionStarted = self::getContainer()->get('request_stack')->getMainRequest()->getSession()->isStarted();

            return 'OK';
        };

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Hej']);
        self::assertResponseIsSuccessful();
        self::assertFalse($sessionStarted);

        $this->client->jsonRequest('GET', "/api/note/$noteId/chat");
        self::assertResponseIsSuccessful();
        self::assertSame(['Hej', 'OK'], array_column($this->json(), 'content'));
    }

    public function testAssistantStopsAtDeadline(): void
    {
        $user = $this->login('chat-owner');
        $this->saveKey($user, AiProvider::Gemini, 'gemini-3.5-flash', 'own-key');
        $noteId = $this->createNote('Plan', 'Treść');
        $clock = self::mockTime();

        FakeAiPlatformFactory::$script = static function () use ($clock): ToolCallResult {
            $clock->sleep(50);

            return new ToolCallResult([new ToolCall('call-'.\count(FakeAiPlatformFactory::$calls), 'list_notes', [])]);
        };

        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Szukaj bez końca']);
        self::assertResponseStatusCodeSame(504);
        self::assertSame('timeout', $this->json()['error']);
        self::assertCount(3, FakeAiPlatformFactory::$calls);

        $this->client->jsonRequest('GET', "/api/note/$noteId/chat");
        self::assertSame([], $this->json());
    }

    public function testProviderTimeoutsAreReportedApartFromNetworkFailures(): void
    {
        $user = $this->login('chat-owner');
        $this->saveKey($user, AiProvider::Gemini, 'gemini-3.5-flash', 'own-key');
        $noteId = $this->createNote('Plan', 'Treść');
        $clock = self::mockTime();

        FakeAiPlatformFactory::$script = static function () use ($clock): never {
            $clock->sleep(AiPlatformFactory::IDLE_TIMEOUT);

            throw new TransportException('Idle timeout reached for "https://example.com".');
        };
        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Hej']);
        self::assertResponseStatusCodeSame(504);
        self::assertSame('timeout', $this->json()['error']);

        FakeAiPlatformFactory::$script = static fn () => throw new TransportException('Could not resolve host: example.com');
        $this->client->jsonRequest('POST', "/api/note/$noteId/chat", ['message' => 'Hej']);
        self::assertResponseStatusCodeSame(502);
        self::assertSame('failed', $this->json()['error']);
    }

    private function saveKey(?User $owner, AiProvider $provider, string $model, string $apiKey): void
    {
        static::getContainer()->get(AiKeys::class)->save($owner, $provider, $model, $apiKey);
    }

    private function createNote(string $title, string $content, string $aiAccess = 'full'): int
    {
        $this->client->jsonRequest('POST', '/api/note/create', ['title' => $title, 'content' => $content, 'aiAccess' => $aiAccess]);
        self::assertResponseStatusCodeSame(201);

        return (int) $this->json()['note'];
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

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.AiKey::class.' k WHERE k.user IS NULL')->execute();
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
