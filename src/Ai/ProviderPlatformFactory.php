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
        return match ($provider) {
            AiProvider::Anthropic => AnthropicFactory::createPlatform($apiKey, $this->httpClient),
            AiProvider::OpenAi => OpenAiFactory::createPlatform($apiKey, $this->httpClient),
            AiProvider::Gemini => GeminiFactory::createPlatform($apiKey, $this->httpClient),
            AiProvider::Mistral => MistralFactory::createPlatform($apiKey, $this->httpClient),
        };
    }
}
