<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\OAuthClients;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class OAuthMetadataController extends AbstractController
{
    public const string MCP_PATH = '/mcp';

    #[Route('/.well-known/oauth-authorization-server', name: 'oauth_authorization_server_metadata', methods: ['GET'])]
    public function authorizationServer(Request $request): JsonResponse
    {
        return $this->publicJson([
            'issuer' => $request->getSchemeAndHttpHost(),
            'authorization_endpoint' => $this->generateUrl('oauth2_authorize', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'token_endpoint' => $this->generateUrl('oauth2_token', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'scopes_supported' => [OAuthClients::SCOPE],
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
        ]);
    }

    #[Route('/.well-known/oauth-protected-resource', name: 'oauth_protected_resource_metadata', methods: ['GET'])]
    #[Route('/.well-known/oauth-protected-resource'.self::MCP_PATH, name: 'oauth_protected_resource_metadata_mcp', methods: ['GET'])]
    public function protectedResource(Request $request): JsonResponse
    {
        return $this->publicJson([
            'resource' => $request->getSchemeAndHttpHost().self::MCP_PATH,
            'authorization_servers' => [$request->getSchemeAndHttpHost()],
            'scopes_supported' => [OAuthClients::SCOPE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Grafit',
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function publicJson(array $data): JsonResponse
    {
        $response = $this->json($data);
        $response->headers->set('Access-Control-Allow-Origin', '*');

        return $response;
    }
}
