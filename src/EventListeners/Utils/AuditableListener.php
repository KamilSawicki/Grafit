<?php

declare(strict_types=1);

namespace App\EventListeners\Utils;

use App\Entity\Utils\AuditableInterface;
use App\Service\AuditAuthor;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
class AuditableListener
{
    public function __construct(
        private readonly AuditAuthor $auditAuthor,
    ) {}

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof AuditableInterface) {
            return;
        }

        $entity->createdBy ??= $this->auditAuthor->current();
        $entity->updatedBy ??= $entity->createdBy;
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof AuditableInterface) {
            return;
        }

        $entity->updatedBy = $this->auditAuthor->current();
    }
}
