<?php

declare(strict_types=1);

namespace App\EventListeners;

use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

#[AsEventListener]
final class OptimisticLockListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if ($exception instanceof OptimisticLockException) {
            $event->setThrowable(new ConflictHttpException('The note was changed in the meantime.', $exception));
        }
    }
}
