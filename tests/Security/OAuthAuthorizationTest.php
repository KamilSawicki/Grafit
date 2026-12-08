<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OAuthAuthorizationTest extends WebTestCase
{
    use OAuthFlowTrait;

    private const array LOGINS = ['oauth-owner', 'oauth-other'];

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge();
    }

    protected function tearDown(): void
    {
        $this->purge();
        parent::tearDown();
    }

    public function testMetadataDescribesServerAndResource(): void
    {
        $this->createUser('oauth-owner');
        $this->browser->request('GET', '/.well-known/oauth-authorization-server');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'issuer' => 'http://localhost',
            'authorization_endpoint' => 'http://localhost/authorize',
            'token_endpoint' => 'http://localhost/token',
            'scopes_supported' => ['mcp'],
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
        ], $this->json());

        foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame([
                'resource' => 'http://localhost/mcp',
                'authorization_servers' => ['http://localhost'],
                'scopes_supported' => ['mcp'],
                'bearer_methods_supported' => ['header'],
                'resource_name' => 'Grafit',
            ], $this->json());
        }
    }

    public function testAuthorizationRequiresLoginAndReturnsToConsent(): void
    {
        [$client] = $this->registerClient($this->createUser('oauth-owner', 'secret'));

        $this->browser->request('GET', $this->authorizeUrl($client));
        self::assertResponseRedirects('/login');

        $this->browser->followRedirect();
        $this->browser->submitForm('Sign in', ['_username' => 'oauth-owner', '_password' => 'secret']);
        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->browser->getResponse()->headers->get('Location');
        self::assertStringStartsWith('http://localhost/authorize?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $returned);
        parse_str((string) parse_url($this->authorizeUrl($client), \PHP_URL_QUERY), $requested);
        self::assertEqualsCanonicalizing($requested, $returned);

        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Allow access?');
        self::assertSelectorTextContains('.login__subtitle', '“Claude”');
        self::assertSelectorTextContains('.consent__uri', self::REDIRECT_URI);
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
    }

    public function testFullFlowIssuesAndRotatesTokens(): void
    {
        $user = $this->createUser('oauth-owner');
        [$client, $secret] = $this->registerClient($user);
        $this->browser->loginUser($user);
        $request = ['grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT_URI];

        $code = $this->authorize($client);

        $this->token([...$request, 'code' => $code, 'code_verifier' => self::VERIFIER]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_request', $this->json()['error']);

        $this->token([...$request, 'code' => $code, 'code_verifier' => self::VERIFIER, 'client_secret' => 'wrong']);
        self::assertResponseStatusCodeSame(401);

        $this->token([...$request, 'code' => $code, 'code_verifier' => 'wrong-verifier-wrong-verifier-wrong-verifier-123', 'client_secret' => $secret]);
        self::assertResponseStatusCodeSame(400);

        $tokens = $this->token([...$request, 'code' => $code, 'code_verifier' => self::VERIFIER, 'client_secret' => $secret]);
        self::assertResponseIsSuccessful();
        self::assertSame('Bearer', $tokens['token_type']);
        self::assertEqualsWithDelta(3600, $tokens['expires_in'], 5);
        $claims = json_decode(base64_decode(strtr(explode('.', $tokens['access_token'])[1], '-_', '+/')), true);
        self::assertSame((string) $user->getId(), $claims['sub']);
        self::assertSame([$client], (array) $claims['aud']);
        self::assertSame(['mcp'], $claims['scopes']);

        $this->token([...$request, 'code' => $code, 'code_verifier' => self::VERIFIER, 'client_secret' => $secret]);
        self::assertResponseStatusCodeSame(400);

        $refresh = ['grant_type' => 'refresh_token', 'client_id' => $client, 'client_secret' => $secret];
        $refreshed = $this->token([...$refresh, 'refresh_token' => $tokens['refresh_token']]);
        self::assertResponseIsSuccessful();
        self::assertNotSame($tokens['refresh_token'], $refreshed['refresh_token']);

        $this->token([...$refresh, 'refresh_token' => $tokens['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testDenyRedirectsWithError(): void
    {
        $user = $this->createUser('oauth-owner');
        [$client] = $this->registerClient($user);
        $this->browser->loginUser($user);

        $this->browser->request('GET', $this->authorizeUrl($client));
        $this->browser->submitForm('Deny');

        self::assertResponseStatusCodeSame(302);
        self::assertSame('access_denied', $this->redirectQuery()['error']);
        self::assertSame('xyz', $this->redirectQuery()['state']);
    }

    public function testConsentRequiresValidCsrfToken(): void
    {
        $user = $this->createUser('oauth-owner');
        [$client] = $this->registerClient($user);
        $this->browser->loginUser($user);

        $this->browser->request('POST', $this->authorizeUrl($client), ['decision' => 'approve', '_csrf_token' => 'forged']);

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('.login__error', 'The form has expired.');
    }

    public function testPkceWithS256IsRequired(): void
    {
        $user = $this->createUser('oauth-owner');
        [$client] = $this->registerClient($user);
        $this->browser->loginUser($user);

        $this->browser->request('GET', $this->authorizeUrl($client, ['code_challenge' => null, 'code_challenge_method' => null]));
        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsStringIgnoringCase('code challenge', (string) $this->browser->getResponse()->getContent());

        $this->browser->request('GET', $this->authorizeUrl($client, ['code_challenge' => self::VERIFIER, 'code_challenge_method' => 'plain']));
        self::assertResponseStatusCodeSame(400);
    }

    public function testForeignClientCannotBeAuthorized(): void
    {
        [$client] = $this->registerClient($this->createUser('oauth-owner'));
        $this->browser->loginUser($this->createUser('oauth-other'));

        $this->browser->request('GET', $this->authorizeUrl($client));

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h1', 'Service unavailable');
    }

    public function testRedirectUriMustBeRegistered(): void
    {
        $user = $this->createUser('oauth-owner');
        [$client] = $this->registerClient($user);
        $this->browser->loginUser($user);

        $this->browser->request('GET', $this->authorizeUrl($client, ['redirect_uri' => 'https://evil.example/callback']));
        self::assertResponseStatusCodeSame(401);
        self::assertFalse($this->browser->getResponse()->isRedirection());

        $this->browser->request('GET', $this->authorizeUrl($client, ['redirect_uri' => 'http://127.0.0.1:51234/callback']));
        self::assertResponseIsSuccessful();
    }

    public function testRevokingAccessInvalidatesRefreshTokens(): void
    {
        $user = $this->createUser('oauth-owner');
        [$client, $secret] = $this->registerClient($user);
        $tokens = $this->obtainTokens($user, $client, $secret);

        $this->browser->jsonRequest('POST', "/api/oauth-client/$client/revoke");
        self::assertResponseStatusCodeSame(204);

        $this->token(['grant_type' => 'refresh_token', 'client_id' => $client, 'client_secret' => $secret, 'refresh_token' => $tokens['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testClientCredentialsGrantIsDisabled(): void
    {
        [$client, $secret] = $this->registerClient($this->createUser('oauth-owner'));

        $this->token(['grant_type' => 'client_credentials', 'client_id' => $client, 'client_secret' => $secret]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('unsupported_grant_type', $this->json()['error']);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->browser->getResponse()->getContent(), true) ?? [];
    }

    private function purge(): void
    {
        $this->em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:logins)')->setParameter('logins', self::LOGINS)->execute();
    }
}
