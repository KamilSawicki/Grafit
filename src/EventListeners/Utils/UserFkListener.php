<?php

declare(strict_types=1);

namespace App\EventListeners\Utils;

use App\Entity\User;
use App\Entity\Utils\UserFkInterface;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

#[AsDoctrineListener(event: Events::prePersist)]
class UserFkListener
{
    public function __construct(
        private readonly Security $security,
    ) {}

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof UserFkInterface || isset($entity->user)) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof User) {
            $entity->user = $user;
        }
    }
}
