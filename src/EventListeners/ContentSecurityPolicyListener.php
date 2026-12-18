<?php

declare(strict_types=1);

namespace App\EventListeners;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Gives HTML pages without their own policy the application's Content Security Policy.
 * Runs after the response is prepared (Content-Type is known) and before the web profiler adds its nonces.
 */
#[AsEventListener(priority: -10)]
final class ContentSecurityPolicyListener
{
    public function __construct(
        #[Autowire(env: 'ASSET_ORIGINS')]
        private readonly string $assetOrigins,
    ) {}

    public function __invoke(ResponseEvent $event): void
    {
        $response = $event->getResponse();

        if (!$event->isMainRequest()
            || !$response->isSuccessful()
            || $response->headers->has('Content-Security-Policy')
            || !str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }

        $assets = trim("'self' ".$this->assetOrigins);
        $sockets = trim(preg_replace('#\bhttp(s?)://#', 'ws$1://', $this->assetOrigins) ?? '');

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src $assets",
            "style-src $assets 'unsafe-inline'",
            "font-src $assets data:",
            "img-src 'self' data: blob: https:",
            trim("connect-src $assets $sockets"),
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]));
    }
}
