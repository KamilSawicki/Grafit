<?php

declare(strict_types=1);

namespace App\EventListeners;

use App\Entity\Note;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;

#[AsDoctrineListener(event: Events::prePersist, priority: -10)]
class NoteNumberListener
{
    public function prePersist(PrePersistEventArgs $args): void
    {
        $note = $args->getObject();
        if (!$note instanceof Note || isset($note->number)) {
            return;
        }

        if ($note->user->getId() === null) {
            $note->number = $note->user->nextNoteNumber();

            return;
        }

        $note->number = (int) $args->getObjectManager()->getConnection()->fetchOne(
            'UPDATE "user" SET last_note_number = last_note_number + 1 WHERE id = ? RETURNING last_note_number',
            [$note->user->getId()],
        );
    }
}
