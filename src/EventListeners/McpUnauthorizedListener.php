<?php

declare(strict_types=1);

namespace App\EventListeners;

use App\Controller\OAuthMetadataController;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsEventListener]
final class McpUnauthorizedListener
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function __invoke(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $path = $event->getRequest()->getPathInfo();

        if ($response->getStatusCode() !== Response::HTTP_UNAUTHORIZED || !str_starts_with($path.'/', OAuthMetadataController::MCP_PATH.'/')) {
            return;
        }

        $metadata = $this->urlGenerator->generate('oauth_protected_resource_metadata_mcp', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $response->headers->set('WWW-Authenticate', \sprintf('Bearer resource_metadata="%s"', $metadata));
    }
}
