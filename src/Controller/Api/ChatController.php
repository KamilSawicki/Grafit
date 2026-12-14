<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\ChatPayload;
use App\Entity\ChatMessage;
use App\Entity\Note;
use App\Enum\AiAccess;
use App\Security\Voter\NoteVoter;
use App\Service\AssistantException;
use App\Service\NoteAssistant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/note/{id}/chat', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_USER')]
#[IsGranted(NoteVoter::OWN, subject: 'note', statusCode: 404)]
final class ChatController extends AbstractController
{
    public function __construct(
        private readonly NoteAssistant $assistant,
    ) {}

    #[Route('', methods: ['GET'])]
    public function history(Note $note): JsonResponse
    {
        $this->denyHiddenNote($note);

        return $this->json(array_map($this->present(...), $this->assistant->history($note)));
    }

    #[Route('', methods: ['POST'])]
    public function ask(Request $request, Note $note, #[MapRequestPayload] ChatPayload $payload): JsonResponse
    {
        $this->denyHiddenNote($note);
        $request->getSession()->save();

        try {
            $messages = $this->assistant->ask($note, trim($payload->message));
        } catch (AssistantException $exception) {
            return $this->json(['error' => $exception->reason], match ($exception->reason) {
                AssistantException::NO_KEY => 409,
                AssistantException::RATE_LIMIT => 429,
                AssistantException::TIMEOUT => 504,
                default => 502,
            });
        }

        return $this->json(['messages' => array_map($this->present(...), $messages)]);
    }

    #[Route('', methods: ['DELETE'])]
    public function clear(Note $note): JsonResponse
    {
        $this->assistant->clear($note);

        return $this->json(null, 204);
    }

    private function denyHiddenNote(Note $note): void
    {
        if ($note->aiAccess === AiAccess::Deny) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @return array{id: string, role: string, content: string, model: ?string, createdAt: string}
     */
    private function present(ChatMessage $message): array
    {
        return [
            'id' => (string) $message->id,
            'role' => $message->role->value,
            'content' => $message->content,
            'model' => $message->model,
            'createdAt' => $message->createdAt->format(\DATE_ATOM),
        ];
    }
}
