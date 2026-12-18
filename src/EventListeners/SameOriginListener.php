<?php

declare(strict_types=1);

namespace App\EventListeners;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Refuses requests that change data in the session-based firewall when the browser says they come from another site (CSRF).
 */
#[AsEventListener(priority: 16)]
final class SameOriginListener
{
    private const array ALLOWED_FETCH_SITES = ['same-origin', 'none'];

    public function __construct(
        private readonly Security $security,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->isMethodSafe()) {
            return;
        }

        $firewall = $this->security->getFirewallConfig($request);

        if ($firewall === null || !$firewall->isSecurityEnabled() || $firewall->isStateless()) {
            return;
        }

        $site = $request->headers->get('Sec-Fetch-Site');
        $origin = $request->headers->get('Origin');

        $crossSite = $site !== null
            ? !\in_array($site, self::ALLOWED_FETCH_SITES, true)
            : $origin !== null && $origin !== $request->getSchemeAndHttpHost();

        if ($crossSite) {
            throw new AccessDeniedHttpException('Cross-site request refused.');
        }
    }
}
