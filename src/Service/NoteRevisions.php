<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\Share;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final class NoteRevisions
{
    public const string MERGE_WINDOW = '5 minutes';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AuditAuthor $auditAuthor,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Saves the note's content and CSS as a new version, or into the last version when the same author created it within the merge window
     * and no share link pins it.
     */
    public function record(Note $note): void
    {
        $revision = $this->mergeable($note);

        if ($revision === null) {
            $revision = new NoteRevision();
            $revision->note = $note;
            $this->em->persist($revision);
        }

        $revision->content = $note->content;
        $revision->css = $note->css;
    }

    private function mergeable(Note $note): ?NoteRevision
    {
        $author = $this->auditAuthor->current();

        if (!isset($note->id) || $author === null) {
            return null;
        }

        $last = $this->em->getRepository(NoteRevision::class)->findOneBy(['note' => $note], ['id' => 'DESC']);

        if (
            $last === null
            || $last->createdBy !== $author
            || $last->createdAt < $this->clock->now()->modify('-'.self::MERGE_WINDOW)
            || $this->em->getRepository(Share::class)->count(['revision' => $last]) > 0
        ) {
            return null;
        }

        return $last;
    }
}
