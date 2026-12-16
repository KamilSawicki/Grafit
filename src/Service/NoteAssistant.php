<?php

declare(strict_types=1);

namespace App\Service;

use App\Ai\AiPlatformFactory;
use App\Ai\McpToolFactory;
use App\Ai\ToolErrorToolbox;
use App\Entity\ChatMessage;
use App\Entity\Note;
use App\Enum\AiAccess;
use App\Enum\ChatRole;
use App\Mcp\NoteTools;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\AI\Agent\Agent;
use Symfony\AI\Agent\Execution\Update\Progress;
use Symfony\AI\Agent\Toolbox\FaultTolerantToolbox;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

#[WithMonologChannel('ai')]
final class NoteAssistant
{
    private const int HISTORY_LIMIT = 40;
    private const int MAX_TOOL_CALLS = 10;
    private const int DEADLINE = 120;
    /** Wall time with Zend Max Execution Timers: the deadline plus the last request to the provider. */
    private const int TIME_LIMIT = self::DEADLINE + AiPlatformFactory::MAX_DURATION + 10;
    private const int NOTE_CONTEXT_LIMIT = 30000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AiKeys $aiKeys,
        private readonly AiPlatformFactory $platforms,
        private readonly NoteTools $noteTools,
        private readonly Anonymizer $anonymizer,
        private readonly AuditAuthor $auditAuthor,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    public function isAvailable(Note $note): bool
    {
        return $note->aiAccess !== AiAccess::Deny && $this->aiKeys->forUser($note->user) !== null;
    }

    /**
     * @return list<ChatMessage>
     */
    public function history(Note $note): array
    {
        return $this->em->getRepository(ChatMessage::class)->findBy(['note' => $note], ['id' => 'ASC']);
    }

    public function clear(Note $note): void
    {
        $this->em->createQueryBuilder()
            ->delete(ChatMessage::class, 'message')
            ->where('message.note = :note')
            ->setParameter('note', $note)
            ->getQuery()
            ->execute();
    }

    /**
     * Sends the question with the conversation so far, lets the model use the note tools and saves both messages.
     *
     * @return array{0: ChatMessage, 1: ChatMessage} the question and the answer
     *
     * @throws AssistantException
     */
    public function ask(Note $note, string $question): array
    {
        if ($note->aiAccess === AiAccess::Deny) {
            throw new AssistantException(AssistantException::UNAVAILABLE);
        }

        $key = $this->aiKeys->forUser($note->user) ?? throw new AssistantException(AssistantException::NO_KEY);
        $history = \array_slice($this->history($note), -self::HISTORY_LIMIT);

        $messages = new MessageBag(
            Message::forSystem($this->instructions($note)),
            ...array_map(
                static fn (ChatMessage $message) => $message->role === ChatRole::User
                    ? Message::ofUser($message->content)
                    : Message::ofAssistant($message->content),
                $history,
            ),
        );
        $messages = $messages->with(Message::ofUser($question));

        $agent = new Agent(
            $this->platforms->create($key->provider, $this->aiKeys->apiKey($key)),
            $key->model,
            toolbox: new FaultTolerantToolbox(new ToolErrorToolbox(new Toolbox([$this->noteTools], new McpToolFactory(), logger: $this->logger))),
            maxToolCalls: self::MAX_TOOL_CALLS,
        );

        set_time_limit(self::TIME_LIMIT);

        $started = $this->clock->now();
        $timedOut = false;
        $run = ['provider' => $key->provider->value, 'model' => $key->model, 'tools' => [], 'requested_at' => []];

        $execution = $agent->call($messages);
        $execution->onProgress(function (Progress $progress) use ($execution, $started, &$timedOut, &$run): void {
            match ($progress->getStage()) {
                Progress::STAGE_MODEL_REQUEST => $run['requested_at'][] = $this->elapsed($started),
                Progress::STAGE_TOOL_CALL => $run['tools'][] = $progress->getPayload()->getName(),
                default => null,
            };

            if ($this->elapsed($started) >= self::DEADLINE) {
                $timedOut = true;
                $execution->cancel();
            }
        });

        try {
            $answer = $this->auditAuthor->actingAs(
                AuditAuthor::assistant($key->model),
                static fn () => $execution->getContent(),
            );
        } catch (AuthenticationException $exception) {
            $this->logger->warning('The AI provider rejected the API key.', $this->context($run, $started));

            throw new AssistantException(AssistantException::INVALID_KEY, $exception);
        } catch (RateLimitExceededException $exception) {
            $this->logger->warning('The AI provider rate limit was exceeded.', $this->context($run, $started));

            throw new AssistantException(AssistantException::RATE_LIMIT, $exception);
        } catch (\Throwable $exception) {
            if ($timedOut || $this->isHttpTimeout($exception, $started)) {
                $this->logger->warning('The AI assistant ran out of time.', $this->context($run, $started));

                throw new AssistantException(AssistantException::TIMEOUT, $exception);
            }

            $this->logger->error('The AI assistant failed: {message}', [...$this->context($run, $started), 'message' => $exception->getMessage(), 'exception' => $exception]);

            throw new AssistantException(AssistantException::FAILED, $exception);
        }

        $this->logger->info('The AI assistant answered.', $this->context($run, $started));

        $asked = $this->message($note, ChatRole::User, $question);
        $answered = $this->message($note, ChatRole::Assistant, \is_string($answer) ? trim($answer) : '');
        $answered->model = $key->model;
        $this->em->flush();

        return [$asked, $answered];
    }

    /**
     * @param array{provider: string, model: string, tools: list<string>, requested_at: list<float>} $run
     *
     * @return array<string, mixed> what the run took, without the content of the conversation
     */
    private function context(array $run, \DateTimeImmutable $started): array
    {
        $elapsed = $this->elapsed($started);
        $ends = $run['requested_at'] === [] ? [] : [...\array_slice($run['requested_at'], 1), $elapsed];

        return [
            'provider' => $run['provider'],
            'model' => $run['model'],
            'model_requests_ms' => array_map(static fn (float $start, float $end) => (int) round(($end - $start) * 1000), $run['requested_at'], $ends),
            'tools' => $run['tools'],
            'duration_ms' => (int) round($elapsed * 1000),
        ];
    }

    private function elapsed(\DateTimeImmutable $since): float
    {
        return (float) $this->clock->now()->format('U.u') - (float) $since->format('U.u');
    }

    /**
     * A request to the provider stopped by the limits of AiPlatformFactory, unlike a quick network failure.
     */
    private function isHttpTimeout(\Throwable $exception, \DateTimeImmutable $started): bool
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof TransportExceptionInterface) {
                return $this->elapsed($started) >= AiPlatformFactory::IDLE_TIMEOUT;
            }
        }

        return false;
    }

    private function message(Note $note, ChatRole $role, string $content): ChatMessage
    {
        $message = new ChatMessage();
        $message->note = $note;
        $message->role = $role;
        $message->content = $content;
        $message->createdAt = $this->clock->now();
        $this->em->persist($message);

        return $message;
    }

    private function instructions(Note $note): string
    {
        $content = $this->anonymizer->anonymize($note->content)->content;
        $context = mb_strlen($content) > self::NOTE_CONTEXT_LIMIT
            ? 'The note is long; read it with the read_note tool.'
            : "Its content (version {$note->version}):\n<note>\n{$content}\n</note>";

        return <<<PROMPT
            You are the assistant built into Grafit, a Markdown note-taking application, talking with {$note->user->getName()} about their notes.
            The conversation is attached to the note {$note->key()} "{$note->title}" with AI access mode "{$note->aiAccess->value}"; it is the subject of the questions unless the user says otherwise.
            {$context}

            Use the tools to list, search, read, create and update notes; notes are identified by keys such as N-12 and to-do lists by keys such as T-12, whose tasks have keys such as T-12-3.
            Notes in access mode "read" cannot be changed, and notes the user has hidden from AI are not available.
            Each piece of sensitive data is replaced by a 32-character placeholder: do not guess the value and keep placeholders unchanged when you update a note.
            For small changes use append_to_note to add text at the end and replace_in_note to change a fragment; send the whole content with update_note only to rewrite most of a note.
            Pass the version of the note you know: the one above for this note, the one read_note returned for others. Change notes only when the user asks for it, and tell them what you changed.
            Reply in the language of the user's messages, in Markdown. Today is {$this->clock->now()->format('Y-m-d')}.
            PROMPT;
    }
}
