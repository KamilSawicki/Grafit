<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Enum\AiProvider;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

readonly class AiKeyPayload
{
    public function __construct(
        public AiProvider $provider,
        #[Assert\NotBlank(message: 'ai_key.model.required')]
        public string $model,
        #[Assert\Length(min: 8, max: 500, minMessage: 'ai_key.api_key.invalid', maxMessage: 'ai_key.api_key.invalid')]
        #[Assert\Regex(pattern: '/^\S+$/', message: 'ai_key.api_key.invalid')]
        public ?string $apiKey = null,
    ) {}

    #[Assert\Callback]
    public function validateModel(ExecutionContextInterface $context): void
    {
        if ($this->model !== '' && !$this->provider->supportsModel($this->model)) {
            $context->buildViolation('ai_key.model.unknown')->atPath('model')->addViolation();
        }
    }
}
