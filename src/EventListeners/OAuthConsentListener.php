<?php

declare(strict_types=1);

namespace App\EventListeners;

use App\Entity\OAuthClient;
use App\Entity\User;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

#[AsEventListener(event: OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE)]
final class OAuthConsentListener
{
    public const string CSRF_TOKEN_ID = 'oauth_authorize';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly Environment $twig,
    ) {}

    public function __invoke(AuthorizationRequestResolveEvent $event): void
    {
        $client = $event->getClient();
        $user = $event->getUser();

        if (!$client instanceof OAuthClient || !$user instanceof User || $client->user->getId() !== $user->getId()) {
            $event->setResponse($this->render('oauth/foreign_client.html.twig', [], Response::HTTP_FORBIDDEN));

            return;
        }

        if (($event->getCodeChallenge() ?? '') === '') {
            throw OAuthServerException::invalidRequest('code_challenge', 'Code challenge (PKCE) is required.');
        }

        $request = $this->requestStack->getCurrentRequest();
        $context = [
            'client' => $client,
            'redirect_uri' => $event->getRedirectUri() ?? (string) ($client->getRedirectUris()[0] ?? ''),
        ];

        if ($request?->isMethod('POST')) {
            if (!$this->csrfTokens->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_csrf_token')))) {
                $event->setResponse($this->render('oauth/authorize.html.twig', [...$context, 'expired' => true], Response::HTTP_BAD_REQUEST));

                return;
            }

            $event->resolveAuthorization($request->request->getString('decision') === 'approve');

            return;
        }

        $event->setResponse($this->render('oauth/authorize.html.twig', [...$context, 'expired' => false]));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render($template, $context), $status, [
            'Content-Security-Policy' => "frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY',
        ]);
    }
}
