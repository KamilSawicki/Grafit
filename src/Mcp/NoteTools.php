<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\User;
use App\Enum\AiAccess;
use App\Service\Anonymizer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Symfony\Bundle\SecurityBundle\Security;

final class NoteTools
{
    private const int SNIPPET_RADIUS = 80;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly Anonymizer $anonymizer,
    ) {}

    /**
     * @return array{notes: list<array<string, mixed>>}
     */
    #[McpTool(name: 'list_notes', title: 'List notes', description: 'Lists the user\'s notes visible to the AI agent: key (e.g. N-12), title, parent note key and access mode ("full" or "read").', annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
    public function listNotes(): array
    {
        return ['notes' => array_map($this->summary(...), $this->visibleNotes())];
    }

    /**
     * @return array{notes: list<array<string, mixed>>}
     */
    #[McpTool(name: 'search_notes', title: 'Search notes', description: 'Finds the user\'s notes whose title or content contains the given text (case-insensitive) and returns them with a matching fragment.', annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
    public function searchNotes(
        #[Schema(description: 'Text to look for in note titles and contents.', minLength: 1)]
        string $query,
        #[Schema(description: 'Maximum number of notes to return.', minimum: 1, maximum: 50)]
        int $limit = 20,
    ): array {
        $query = trim($query);
        $found = [];

        foreach ($this->visibleNotes() as $note) {
            $content = $this->anonymizer->anonymize($note->content)->content;
            $position = mb_stripos($content, $query);

            if ($position === false && mb_stripos($note->title, $query) === false) {
                continue;
            }

            $found[] = [...$this->summary($note), 'snippet' => $this->snippet($content, $position === false ? 0 : $position)];

            if (\count($found) >= $limit) {
                break;
            }
        }

        return ['notes' => $found];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(name: 'read_note', title: 'Read note', description: 'Returns a note in Markdown with its links in the tree. Each piece of sensitive data is replaced in the content by a 32-character placeholder; "hidden" maps each placeholder to a description of the withheld value. Keep placeholders unchanged when quoting the content.', annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
    public function readNote(
        #[Schema(description: 'Note key, e.g. N-12.', pattern: '^N-[0-9]+$')]
        string $key,
    ): array {
        $note = $this->findVisible($key) ?? throw new ToolCallException(\sprintf('Note %s does not exist or is not available to the AI agent.', $key));
        $anonymized = $this->anonymizer->anonymize($note->content);

        return [
            ...$this->summary($note),
            'children' => array_values(array_map(
                static fn (Note $child) => $child->key(),
                array_filter($note->subs->toArray(), $this->isVisible(...)),
            )),
            'related' => array_values(array_map(
                static fn (Note $related) => $related->key(),
                array_filter($note->related->toArray(), $this->isVisible(...)),
            )),
            'updatedAt' => $note->updatedAt->format(\DATE_ATOM),
            'version' => $note->version,
            'content' => $anonymized->content,
            'hidden' => (object) $anonymized->hidden,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_note', title: 'Create note', description: 'Creates a new note with access mode "full", at the top level or as a sub-note of a note with access mode "full". Sensitive data can be written as #[hidden](value)(description). Saves the first version of the note. Returns the note as read_note does.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false))]
    public function createNote(
        #[Schema(description: 'Title of the note.', minLength: 1, maxLength: 255)]
        string $title,
        #[Schema(description: 'Markdown content of the note.')]
        string $content = '',
        #[Schema(description: 'Key of the parent note, e.g. N-12; omit to create a top-level note.', pattern: '^N-[0-9]+$')]
        ?string $parent = null,
    ): array {
        $note = new Note();
        $note->user = $this->user();
        $note->title = $this->validTitle($title);
        $note->content = $content;

        if ($parent !== null) {
            $note->parent = $this->findVisible($parent) ?? throw new ToolCallException(\sprintf('Note %s does not exist or is not available to the AI agent.', $parent));

            if ($note->parent->aiAccess !== AiAccess::Full) {
                throw new ToolCallException(\sprintf('Note %s is read-only for the AI agent.', $parent));
            }
        }

        $note->hash = $note->contentHash();
        $this->em->persist($note);
        $this->addRevision($note);
        $this->em->flush();

        return $this->readNote($note->key());
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_note', title: 'Update note', description: 'Replaces the title and/or the whole Markdown content of a note with access mode "full". Send the content in the form read_note returned it: each placeholder of sensitive data left in place keeps its value, a removed placeholder deletes that value. New sensitive data can be written as #[hidden](value)(description). Every call saves a new version of the note. Pass the version read_note returned so that the update is refused if the note was changed in the meantime. Returns the note as read_note does.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false))]
    public function updateNote(
        #[Schema(description: 'Note key, e.g. N-12.', pattern: '^N-[0-9]+$')]
        string $key,
        #[Schema(description: 'New title; omit to keep the current one.', minLength: 1, maxLength: 255)]
        ?string $title = null,
        #[Schema(description: 'New Markdown content replacing the whole note; omit to keep the current one.')]
        ?string $content = null,
        #[Schema(description: 'Note version returned by read_note; the update is refused if the note has changed since. Omit to update without checking.', minimum: 1)]
        ?int $version = null,
    ): array {
        $note = $this->editableNote($key);

        if ($title === null && $content === null) {
            throw new ToolCallException('Provide a new title, new content or both.');
        }

        $this->checkVersion($note, $version);

        if ($title !== null) {
            $note->title = $this->validTitle($title);
        }

        $this->save($note, $content);

        return $this->readNote($key);
    }

    /**
     * @return array{key: string, title: string, version: int}
     */
    #[McpTool(name: 'append_to_note', title: 'Append to note', description: 'Adds text at the end of a note with access mode "full", on a new line, without sending the whole content: use it to add a line, a list item or a section. Placeholders of sensitive data in the text are kept, new sensitive data can be written as #[hidden](value)(description). Every call saves a new version of the note. Returns the key, title and new version of the note.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false))]
    public function appendToNote(
        #[Schema(description: 'Note key, e.g. N-12.', pattern: '^N-[0-9]+$')]
        string $key,
        #[Schema(description: 'Markdown text to add; start it with an empty line to begin a new paragraph.', minLength: 1)]
        string $text,
        #[Schema(description: 'Note version returned by read_note; the change is refused if the note has changed since. Omit to append without checking.', minimum: 1)]
        ?int $version = null,
    ): array {
        $note = $this->editableNote($key);

        if ($text === '') {
            throw new ToolCallException('Provide the text to append.');
        }

        $this->checkVersion($note, $version);
        $content = $this->anonymizer->anonymize($note->content)->content;
        $this->save($note, $content === '' || str_ends_with($content, "\n") ? $content.$text : $content."\n".$text);

        return $this->changed($note);
    }

    /**
     * @return array{key: string, title: string, version: int}
     */
    #[McpTool(name: 'replace_in_note', title: 'Replace in note', description: 'Replaces one fragment of a note with access mode "full" without sending the whole content: use it to fix or change a word, a line or a paragraph. The fragment is matched exactly, including placeholders of sensitive data, and must occur in the content once; add surrounding text to make it unique. New sensitive data can be written as #[hidden](value)(description). Every call saves a new version of the note. Returns the key, title and new version of the note.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false))]
    public function replaceInNote(
        #[Schema(description: 'Note key, e.g. N-12.', pattern: '^N-[0-9]+$')]
        string $key,
        #[Schema(description: 'Exact fragment of the content, as read_note returned it.', minLength: 1)]
        string $find,
        #[Schema(description: 'Text to put in place of the fragment; empty to delete it.')]
        string $replace,
        #[Schema(description: 'Note version returned by read_note; the change is refused if the note has changed since. Omit to replace without checking.', minimum: 1)]
        ?int $version = null,
    ): array {
        $note = $this->editableNote($key);

        if ($find === '') {
            throw new ToolCallException('Provide the fragment to replace.');
        }

        $this->checkVersion($note, $version);
        $content = $this->anonymizer->anonymize($note->content)->content;
        $occurrences = substr_count($content, $find);

        if ($occurrences !== 1) {
            throw new ToolCallException($occurrences === 0
                ? \sprintf('The fragment does not occur in note %s. Read the note and copy the fragment exactly.', $key)
                : \sprintf('The fragment occurs %d times in note %s. Add surrounding text to make it unique.', $occurrences, $key));
        }

        $position = strpos($content, $find);
        $this->save($note, substr_replace($content, $replace, $position, \strlen($find)));

        return $this->changed($note);
    }

    private function editableNote(string $key): Note
    {
        $note = $this->findVisible($key) ?? throw new ToolCallException(\sprintf('Note %s does not exist or is not available to the AI agent.', $key));

        if ($note->aiAccess !== AiAccess::Full) {
            throw new ToolCallException(\sprintf('Note %s is read-only for the AI agent.', $key));
        }

        return $note;
    }

    private function checkVersion(Note $note, ?int $version): void
    {
        if ($version !== null && $version !== $note->version) {
            throw $this->conflict($note->key());
        }
    }

    /**
     * Saves the note as a new version, with the content given in the anonymized form.
     */
    private function save(Note $note, ?string $content): void
    {
        if ($content !== null) {
            $note->content = $this->anonymizer->deanonymize($content, $note->content);
            $note->autosave = false;
        }

        $note->hash = $note->contentHash();
        $this->addRevision($note);

        try {
            $this->em->flush();
        } catch (OptimisticLockException) {
            throw $this->conflict($note->key());
        }
    }

    /**
     * @return array{key: string, title: string, version: int}
     */
    private function changed(Note $note): array
    {
        return ['key' => $note->key(), 'title' => $note->title, 'version' => $note->version];
    }

    private function validTitle(string $title): string
    {
        $title = trim($title);

        if ($title === '' || mb_strlen($title) > 255) {
            throw new ToolCallException('The title must have between 1 and 255 characters.');
        }

        return $title;
    }

    private function addRevision(Note $note): void
    {
        $revision = new NoteRevision();
        $revision->note = $note;
        $revision->content = $note->content;
        $revision->css = $note->css;
        $this->em->persist($revision);
    }

    /**
     * @return list<Note>
     */
    private function visibleNotes(): array
    {
        return array_values(array_filter(
            $this->em->getRepository(Note::class)->findBy(['user' => $this->user()], ['number' => 'ASC']),
            $this->isVisible(...),
        ));
    }

    private function findVisible(string $key): ?Note
    {
        if (preg_match('/^'.Note::KEY_PREFIX.'(\d+)$/', $key, $matches) !== 1) {
            return null;
        }

        $note = $this->em->getRepository(Note::class)->findOneBy(['user' => $this->user(), 'number' => (int) $matches[1]]);

        return $note !== null && $this->isVisible($note) ? $note : null;
    }

    private function isVisible(Note $note): bool
    {
        return $note->aiAccess !== AiAccess::Deny;
    }

    /**
     * @return array{key: string, title: string, parent: ?string, access: string}
     */
    private function summary(Note $note): array
    {
        return [
            'key' => $note->key(),
            'title' => $note->title,
            'parent' => $note->parent !== null && $this->isVisible($note->parent) ? $note->parent->key() : null,
            'access' => $note->aiAccess->value,
        ];
    }

    private function snippet(string $content, int $position): string
    {
        $start = max(0, $position - self::SNIPPET_RADIUS);
        $snippet = mb_substr($content, $start, 2 * self::SNIPPET_RADIUS);

        return ($start > 0 ? '…' : '').trim($snippet).($start + 2 * self::SNIPPET_RADIUS < mb_strlen($content) ? '…' : '');
    }

    private function conflict(string $key): ToolCallException
    {
        return new ToolCallException(\sprintf('Note %s has been changed in the meantime. Read it again and repeat the update.', $key));
    }

    private function user(): User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : throw new ToolCallException('The access token is not bound to a Grafit user.');
    }
}
