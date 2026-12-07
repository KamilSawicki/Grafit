<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AppVersion
{
    private const int SHORT_COMMIT_LENGTH = 7;

    public function __construct(
        #[Autowire('%env(APP_VERSION)%')]
        private string $version,
        #[Autowire('%env(APP_COMMIT)%')]
        private string $commit,
        #[Autowire('%env(APP_BUILD_DATE)%')]
        private string $buildDate,
    ) {
    }

    /**
     * @return array{version: string, commit: ?string, buildDate: ?string}
     */
    public function toArray(): array
    {
        return [
            'version' => '' !== $this->version ? $this->version : 'dev',
            'commit' => '' !== $this->commit ? substr($this->commit, 0, self::SHORT_COMMIT_LENGTH) : null,
            'buildDate' => '' !== $this->buildDate ? $this->buildDate : null,
        ];
    }
}
