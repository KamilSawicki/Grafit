<?php

declare(strict_types=1);

namespace App\EventListeners;

use App\Repository\UserRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsEventListener(priority: 10)]
class SetupRedirectListener
{
    private const string ALLOWED_PATHS = '#^/(setup|api/setup|_profiler|_wdt|_error)(/|$)#';

    public function __construct(
        private readonly UserRepository $users,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || preg_match(self::ALLOWED_PATHS, $event->getRequest()->getPathInfo())) {
            return;
        }

        if (!$this->users->hasAny()) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('setup')));
        }
    }
}
