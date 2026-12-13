<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Lets work done on the user's behalf, e.g. by the AI assistant, be signed with another author.
 */
final class AuditAuthor
{
    public const string ASSISTANT_PREFIX = 'ai:';

    private ?string $author = null;

    public function current(): ?string
    {
        return $this->author;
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
