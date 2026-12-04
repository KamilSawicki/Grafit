<?php

declare(strict_types=1);

namespace App\Dto\Api;

use Symfony\Component\Validator\Constraints as Assert;

readonly class SetupDomainPayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^[^:]+(:\d{1,5})?$/')]
        public string $domain,
    ) {}

    #[Assert\Hostname(requireTld: false)]
    public function getHost(): string
    {
        return explode(':', $this->domain, 2)[0];
    }

    #[Assert\Range(min: 1, max: 65535)]
    public function getPort(): ?int
    {
        $port = explode(':', $this->domain, 2)[1] ?? '';

        return ctype_digit($port) ? (int) $port : null;
    }
}
