<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enum\AiProvider;
use Symfony\AI\Platform\Bridge\Anthropic\Factory as AnthropicFactory;
use Symfony\AI\Platform\Bridge\Gemini\Factory as GeminiFactory;
use Symfony\AI\Platform\Bridge\Mistral\Factory as MistralFactory;
use Symfony\AI\Platform\Bridge\OpenAi\Factory as OpenAiFactory;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ProviderPlatformFactory implements AiPlatformFactory
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {}

    public function create(AiProvider $provider, #[\SensitiveParameter] string $apiKey): PlatformInterface
    {
        $httpClient = $this->httpClient->withOptions(['timeout' => self::IDLE_TIMEOUT, 'max_duration' => self::MAX_DURATION]);

        return match ($provider) {
            AiProvider::Anthropic => AnthropicFactory::createPlatform($apiKey, $httpClient),
            AiProvider::OpenAi => OpenAiFactory::createPlatform($apiKey, $httpClient),
            AiProvider::Gemini => GeminiFactory::createPlatform($apiKey, $httpClient),
            AiProvider::Mistral => MistralFactory::createPlatform($apiKey, $httpClient),
        };
    }
}
