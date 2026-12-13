<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\AI\Platform\Bridge\Anthropic\ModelCatalog as AnthropicCatalog;
use Symfony\AI\Platform\Bridge\Gemini\ModelCatalog as GeminiCatalog;
use Symfony\AI\Platform\Bridge\Mistral\ModelCatalog as MistralCatalog;
use Symfony\AI\Platform\Bridge\OpenAi\ModelCatalog as OpenAiCatalog;
use Symfony\AI\Platform\Capability;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;

enum AiProvider: string
{
    case Anthropic = 'anthropic';
    case OpenAi = 'openai';
    case Gemini = 'gemini';
    case Mistral = 'mistral';

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Anthropic',
            self::OpenAi => 'OpenAI',
            self::Gemini => 'Google Gemini',
            self::Mistral => 'Mistral AI',
        };
    }

    public function defaultModel(): string
    {
        return match ($this) {
            self::Anthropic => 'claude-sonnet-5-5',
            self::OpenAi => 'gpt-5.5',
            self::Gemini => 'gemini-3.5-flash',
            self::Mistral => 'mistral-large-latest',
        };
    }

    /**
     * Models of the provider that can hold a conversation and call tools.
     *
     * @return list<string>
     */
    public function models(): array
    {
        $models = [];

        foreach ($this->catalog()->getModels() as $name => $model) {
            $capabilities = $model['capabilities'] ?? [];

            if (\in_array(Capability::TOOL_CALLING, $capabilities, true) && \in_array(Capability::INPUT_MESSAGES, $capabilities, true)) {
                $models[] = (string) $name;
            }
        }

        return $models;
    }

    public function supportsModel(string $model): bool
    {
        return \in_array($model, $this->models(), true);
    }

    private function catalog(): ModelCatalogInterface
    {
        return match ($this) {
            self::Anthropic => new AnthropicCatalog(),
            self::OpenAi => new OpenAiCatalog(),
            self::Gemini => new GeminiCatalog(),
            self::Mistral => new MistralCatalog(),
        };
    }
}
