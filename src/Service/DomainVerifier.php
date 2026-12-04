<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class DomainVerifier
{
    private const string CACHE_KEY = 'setup_domain_token';
    private const array SCHEMES = ['https', 'http'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $cache,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function verify(string $domain): bool
    {
        $token = bin2hex(random_bytes(16));
        $this->cache->save($this->cache->getItem(self::CACHE_KEY)->set($token)->expiresAfter(60));

        try {
            $path = $this->urlGenerator->generate('setup_domain_verify', ['token' => $token]);

            foreach (self::SCHEMES as $scheme) {
                try {
                    $response = $this->httpClient->request('GET', "$scheme://$domain$path", ['timeout' => 5, 'max_duration' => 10]);

                    if ($response->getStatusCode() === 204) {
                        return true;
                    }
                } catch (TransportExceptionInterface) {
                }
            }

            return false;
        } finally {
            $this->cache->deleteItem(self::CACHE_KEY);
        }
    }

    public function isValidToken(string $token): bool
    {
        $item = $this->cache->getItem(self::CACHE_KEY);

        return $item->isHit() && hash_equals((string) $item->get(), $token);
    }
}
