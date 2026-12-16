<?php

declare(strict_types=1);

namespace App\Service;

use League\Bundle\OAuth2ServerBundle\Security\Authentication\Token\OAuth2Token;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Lets work done on the user's behalf, e.g. by the AI assistant, be signed with another author.
 */
final class AuditAuthor
{
    public const string ASSISTANT_PREFIX = 'ai:';

    private ?string $author = null;

    public function __construct(
        private readonly Security $security,
    ) {}

    /**
     * The author set by actingAs(), otherwise the OAuth client or the logged-in user.
     */
    public function current(): ?string
    {
        if ($this->author !== null) {
            return $this->author;
        }

        $token = $this->security->getToken();

        return $token instanceof OAuth2Token ? $token->getOAuthClientId() : $token?->getUserIdentifier();
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function actingAs(string $author, callable $work): mixed
    {
        $previous = $this->author;
        $this->author = $author;

        try {
            return $work();
        } finally {
            $this->author = $previous;
        }
    }

    public static function assistant(string $model): string
    {
        return self::ASSISTANT_PREFIX.$model;
    }
}
