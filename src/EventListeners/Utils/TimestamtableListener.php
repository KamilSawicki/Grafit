<?php

declare(strict_types=1);

namespace App\EventListeners\Utils;

use App\Entity\Utils\TimestamptableInterface;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Clock\ClockInterface;

#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
class TimestamtableListener
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof TimestamptableInterface) {
            return;
        }

        $entity->createdAt = $this->clock->now();
        $entity->updatedAt = $entity->createdAt;
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof TimestamptableInterface) {
            return;
        }

        $entity->updatedAt = $this->clock->now();
    }
}
