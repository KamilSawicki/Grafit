<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Note;
use App\Entity\User;
use App\Enum\AiAccess;
use App\Enum\NoteType;
use App\Service\Anonymizer;
use App\Service\NoteRevisions;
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
    private const string KEY_SCHEMA = '^[NT]-[0-9]+$';
    private const string SOURCES = ' To copy sensitive data from other notes, put their placeholders in the text and list those notes in "sources"; a placeholder from a note not listed there is refused.';
    private const string SOURCES_SCHEMA = 'Keys of other notes whose sensitive data placeholders occur in the text, e.g. ["N-3"]; their values are copied from those notes.';
    private const string TASK_SYNTAX = 'A to-do list (key T-12) keeps its tasks in the content as list items "- [ ]{3} text" (open) or "- [x]{3} text" (done), nested by indentation; {3} is the task number, so the task key is T-12-3. Keep the {n} markers unchanged, never add or renumber them: add tasks with add_task and tick them with set_task_done.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly Anonymizer $anonymizer,
        private readonly NoteRevisions $revisions,
    ) {}

    /**
     * @return array{notes: list<array<string, mixed>>}
     */
    #[McpTool(name: 'list_notes', title: 'List notes', description: 'Lists the user\'s notes and to-do lists visible to the AI agent: key (N-12 for a note, T-12 for a to-do list), type ("note" or "todo"), title, parent key and access mode ("full" or "read").', annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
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
    #[McpTool(name: 'read_note', title: 'Read note', description: 'Returns a note or a to-do list in Markdown with its links in the tree. Each piece of sensitive data is replaced in the content by a 32-character placeholder; "hidden" maps each placeholder to a description of the withheld value. Keep placeholders unchanged when quoting the content. '.self::TASK_SYNTAX, annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
    public function readNote(
        #[Schema(description: 'Key of the note or to-do list, e.g. N-12 or T-12.', pattern: self::KEY_SCHEMA)]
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
    #[McpTool(name: 'create_note', title: 'Create note', description: 'Creates a new note or to-do list with access mode "full", at the top level or under a note or to-do list with access mode "full". Sensitive data can be written as #[hidden](value)(description).'.self::SOURCES.' Saves the first version. Returns it as read_note does. '.self::TASK_SYNTAX.' Create a to-do list without tasks, then add them with add_task.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false))]
    public function createNote(
        #[Schema(description: 'Title of the note.', minLength: 1, maxLength: 255)]
        string $title,
        #[Schema(description: 'Markdown content of the note.')]
        string $content = '',
        #[Schema(description: 'Key of the parent note or to-do list, e.g. N-12; omit to create it at the top level.', pattern: self::KEY_SCHEMA)]
        ?string $parent = null,
        #[Schema(description: 'Type: "note" (default) or "todo" for a to-do list.', enum: ['note', 'todo'])]
        string $type = 'note',
        #[Schema(description: self::SOURCES_SCHEMA, items: ['type' => 'string', 'pattern' => self::KEY_SCHEMA])]
        array $sources = [],
    ): array {
        $note = new Note();
        $note->user = $this->user();
        $note->type = NoteType::tryFrom($type) ?? throw new ToolCallException('The type must be "note" or "todo".');
        $note->title = $this->validTitle($title);
        $note->content = $this->restore($content, '', $sources);
        $this->checkTaskNumbers($note, $content);

        if ($parent !== null) {
            $note->parent = $this->findVisible($parent) ?? throw new ToolCallException(\sprintf('Note %s does not exist or is not available to the AI agent.', $parent));

            if ($note->parent->aiAccess !== AiAccess::Full) {
                throw new ToolCallException(\sprintf('Note %s is read-only for the AI agent.', $parent));
            }
        }

        $note->hash = $note->contentHash();
        $note->trackTasks();
        $this->em->persist($note);
        $this->revisions->record($note);
        $this->em->flush();

        return $this->readNote($note->key());
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_note', title: 'Update note', description: 'Replaces the title and/or the whole Markdown content of a note with access mode "full". Send the content in the form read_note returned it: each placeholder of sensitive data left in place keeps its value, a removed placeholder deletes that value. New sensitive data can be written as #[hidden](value)(description).'.self::SOURCES.' Saves a new version of the note, or updates the last one if this agent saved it within the last 5 minutes. Pass the version read_note returned so that the update is refused if the note was changed in the meantime. Returns the note as read_note does. In a to-do list keep the {n} task markers unchanged.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false))]
    public function updateNote(
        #[Schema(description: 'Key of the note or to-do list, e.g. N-12 or T-12.', pattern: self::KEY_SCHEMA)]
        string $key,
        #[Schema(description: 'New title; omit to keep the current one.', minLength: 1, maxLength: 255)]
        ?string $title = null,
        #[Schema(description: 'New Markdown content replacing the whole note; omit to keep the current one.')]
        ?string $content = null,
        #[Schema(description: 'Note version returned by read_note; the update is refused if the note has changed since. Omit to update without checking.', minimum: 1)]
        ?int $version = null,
        #[Schema(description: self::SOURCES_SCHEMA, items: ['type' => 'string', 'pattern' => self::KEY_SCHEMA])]
        array $sources = [],
    ): array {
        $note = $this->editableNote($key);

        if ($title === null && $content === null) {
            throw new ToolCallException('Provide a new title, new content or both.');
        }

        $this->checkVersion($note, $version);

        if ($title !== null) {
            $note->title = $this->validTitle($title);
        }

        $this->save($note, $content, $sources);

        return $this->readNote($key);
    }

    /**
     * @return array{key: string, title: string, version: int}
     */
    #[McpTool(name: 'append_to_note', title: 'Append to note', description: 'Adds text at the end of a note with access mode "full", on a new line, without sending the whole content: use it to add a line, a list item or a section; add tasks to a to-do list with add_task instead. Placeholders of sensitive data in the text are kept, new sensitive data can be written as #[hidden](value)(description).'.self::SOURCES.' Saves a new version of the note, or updates the last one if this agent saved it within the last 5 minutes. Returns the key, title and new version of the note.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false))]
    public function appendToNote(
        #[Schema(description: 'Key of the note or to-do list, e.g. N-12 or T-12.', pattern: self::KEY_SCHEMA)]
        string $key,
        #[Schema(description: 'Markdown text to add; start it with an empty line to begin a new paragraph.', minLength: 1)]
        string $text,
        #[Schema(description: 'Note version returned by read_note; the change is refused if the note has changed since. Omit to append without checking.', minimum: 1)]
        ?int $version = null,
        #[Schema(description: self::SOURCES_SCHEMA, items: ['type' => 'string', 'pattern' => self::KEY_SCHEMA])]
        array $sources = [],
    ): array {
        $note = $this->editableNote($key);

        if ($text === '') {
            throw new ToolCallException('Provide the text to append.');
        }

        $this->checkVersion($note, $version);
        $content = $this->anonymizer->anonymize($note->content)->content;
        $this->save($note, $content === '' || str_ends_with($content, "\n") ? $content.$text : $content."\n".$text, $sources);

        return $this->changed($note);
    }

    /**
     * @return array{key: string, title: string, version: int}
     */
    #[McpTool(name: 'replace_in_note', title: 'Replace in note', description: 'Replaces one fragment of a note with access mode "full" without sending the whole content: use it to fix or change a word, a line or a paragraph. In a to-do list keep the {n} task markers unchanged. The fragment is matched exactly, including placeholders of sensitive data, and must occur in the content once; add surrounding text to make it unique. New sensitive data can be written as #[hidden](value)(description).'.self::SOURCES.' Saves a new version of the note, or updates the last one if this agent saved it within the last 5 minutes. Returns the key, title and new version of the note.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false))]
    public function replaceInNote(
        #[Schema(description: 'Key of the note or to-do list, e.g. N-12 or T-12.', pattern: self::KEY_SCHEMA)]
        string $key,
        #[Schema(description: 'Exact fragment of the content, as read_note returned it.', minLength: 1)]
        string $find,
        #[Schema(description: 'Text to put in place of the fragment; empty to delete it.')]
        string $replace,
        #[Schema(description: 'Note version returned by read_note; the change is refused if the note has changed since. Omit to replace without checking.', minimum: 1)]
        ?int $version = null,
        #[Schema(description: self::SOURCES_SCHEMA, items: ['type' => 'string', 'pattern' => self::KEY_SCHEMA])]
        array $sources = [],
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
        $this->save($note, substr_replace($content, $replace, $position, \strlen($find)), $sources);

        return $this->changed($note);
    }

    /**
     * @return array{task: string, key: string, title: string, version: int}
     */
    #[McpTool(name: 'add_task', title: 'Add task', description: 'Adds a task at the end of a to-do list with access mode "full" and gives it the next task number. Returns the key of the new task (e.g. T-12-4) and the new version of the list. '.self::TASK_SYNTAX, annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false))]
    public function addTask(
        #[Schema(description: 'Key of the to-do list, e.g. T-12.', pattern: '^T-[0-9]+$')]
        string $key,
        #[Schema(description: 'Text of the task, in one line of Markdown.', minLength: 1)]
        string $text,
        #[Schema(description: 'Whether the task is already done.')]
        bool $done = false,
        #[Schema(description: 'Version of the list returned by read_note; the change is refused if the list has changed since. Omit to add without checking.', minimum: 1)]
        ?int $version = null,
    ): array {
        $note = $this->editableTodo($key);
        $text = trim($text);

        if ($text === '' || preg_match('/[\r\n]/', $text) === 1) {
            throw new ToolCallException('Provide the text of the task in one line.');
        }

        $this->checkVersion($note, $version);
        $number = $note->nextTaskNumber();
        $line = \sprintf('- [%s]{%d} %s', $done ? 'x' : ' ', $number, $text);
        $content = $this->anonymizer->anonymize($note->content)->content;
        $this->save($note, $content === '' || str_ends_with($content, "\n") ? $content.$line : $content."\n".$line);

        return ['task' => $note->key().'-'.$number, ...$this->changed($note)];
    }

    /**
     * @return array{task: string, key: string, title: string, version: int}
     */
    #[McpTool(name: 'set_task_done', title: 'Set task done', description: 'Marks a task of a to-do list with access mode "full" as done or not done. Returns the key of the task and the new version of the list.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false))]
    public function setTaskDone(
        #[Schema(description: 'Key of the task, e.g. T-12-3.', pattern: '^T-[0-9]+-[0-9]+$')]
        string $task,
        #[Schema(description: 'True to mark the task as done, false to reopen it.')]
        bool $done = true,
        #[Schema(description: 'Version of the list returned by read_note; the change is refused if the list has changed since. Omit to change without checking.', minimum: 1)]
        ?int $version = null,
    ): array {
        if (preg_match('/^(T-\d+)-([1-9]\d*)$/', $task, $matches) !== 1) {
            throw new ToolCallException(\sprintf('Task %s does not exist.', $task));
        }

        $note = $this->editableTodo($matches[1]);
        $this->checkVersion($note, $version);
        $content = $this->anonymizer->anonymize($note->content)->content;
        $pattern = '/^([ \t]*(?:[-*+]|\d+[.)])[ \t]+)\[[ xX]?\](\{'.$matches[2].'\})/m';
        $occurrences = preg_match_all($pattern, $content);

        if ($occurrences !== 1) {
            throw new ToolCallException($occurrences === 0
                ? \sprintf('Task %s does not exist.', $task)
                : \sprintf('Task number {%s} occurs %d times in %s; fix the list first.', $matches[2], $occurrences, $matches[1]));
        }

        $this->save($note, (string) preg_replace($pattern, '${1}['.($done ? 'x' : ' ').']${2}', $content, 1));

        return ['task' => $task, ...$this->changed($note)];
    }

    private function editableTodo(string $key): Note
    {
        $note = $this->editableNote($key);

        if ($note->type !== NoteType::Todo) {
            throw new ToolCallException(\sprintf('%s is not a to-do list.', $key));
        }

        return $note;
    }

    /**
     * Refuses content of a to-do list that repeats a task number or uses one that was never assigned.
     */
    private function checkTaskNumbers(Note $note, string $content, string $previous = ''): void
    {
        if ($note->type !== NoteType::Todo) {
            return;
        }

        $before = array_count_values(Note::taskNumbers($previous));

        foreach (array_count_values(Note::taskNumbers($content)) as $number => $count) {
            if ($count > 1 && $count > ($before[$number] ?? 0)) {
                throw new ToolCallException(\sprintf('Task number {%d} would occur more than once. Keep the {n} markers unchanged and add tasks with add_task.', $number));
            }

            if ($number > $note->lastTask() && !isset($before[$number])) {
                throw new ToolCallException(\sprintf('Task number {%d} has not been assigned. Do not add {n} markers yourself; add tasks with add_task.', $number));
            }
        }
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
     *
     * @param list<string> $sources keys of other notes whose sensitive data the content copies
     */
    private function save(Note $note, ?string $content, array $sources = []): void
    {
        if ($content !== null) {
            $this->checkTaskNumbers($note, $content, $this->anonymizer->anonymize($note->content)->content);
            $note->content = $this->restore($content, $note->content, $sources);
            $note->autosave = false;
            $note->trackTasks();
        }

        $note->hash = $note->contentHash();
        $this->revisions->record($note);

        try {
            $this->em->flush();
        } catch (OptimisticLockException) {
            throw $this->conflict($note->key());
        }
    }

    /**
     * Turns content in the anonymized form back into note content, refusing placeholders whose source is unknown.
     *
     * @param list<string> $sources
     */
    private function restore(string $content, string $previous, array $sources): string
    {
        $sourceContents = [$previous, ...$this->sourceContents($sources)];
        $unresolved = array_diff($this->anonymizer->unresolved($content, ...$sourceContents), $this->anonymizer->unresolved($previous));

        if ($unresolved !== []) {
            throw new ToolCallException(\sprintf('Placeholder %s has no source. List the note it comes from in "sources"; a placeholder of sensitive data that has been changed or deleted cannot be used.', reset($unresolved)));
        }

        return $this->anonymizer->deanonymize($content, ...$sourceContents);
    }

    /**
     * @param list<string> $sources
     *
     * @return list<string>
     */
    private function sourceContents(array $sources): array
    {
        return array_map(
            fn (string $key) => ($this->findVisible($key) ?? throw new ToolCallException(\sprintf('Source note %s does not exist or is not available to the AI agent.', $key)))->content,
            array_values(array_unique($sources)),
        );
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
        if (preg_match(Note::KEY_PATTERN, $key, $matches) !== 1) {
            return null;
        }

        $note = $this->em->getRepository(Note::class)->findOneBy(['user' => $this->user(), 'number' => (int) $matches[2]]);

        return $note !== null && $note->key() === $key && $this->isVisible($note) ? $note : null;
    }

    private function isVisible(Note $note): bool
    {
        return $note->aiAccess !== AiAccess::Deny;
    }

    /**
     * @return array{key: string, type: string, title: string, parent: ?string, access: string}
     */
    private function summary(Note $note): array
    {
        return [
            'key' => $note->key(),
            'type' => $note->type->value,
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
