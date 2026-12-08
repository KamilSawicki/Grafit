<?php

declare(strict_types=1);

namespace App\Dto\Api;

use App\Validator\RedirectUri;
use Symfony\Component\Validator\Constraints as Assert;

readonly class OAuthClientPayload
{
    /**
     * @param list<string> $redirectUris
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 128)]
        public string $name,
        #[Assert\Count(min: 1, max: 10)]
        #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 2000), new RedirectUri()])]
        public array $redirectUris = [],
    ) {}
}
