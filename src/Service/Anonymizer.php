<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\AnonymizedContent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class Anonymizer
{
    private const string PLACEHOLDER_PATTERN = '/(?<![0-9a-fA-F])[0-9a-f]{32}(?![0-9a-fA-F])/';

    private readonly string $key;

    public function __construct(#[Autowire('%kernel.secret%')] string $secret)
    {
        $this->key = hash_hmac('sha256', 'hidden-data-anonymizer', $secret, true);
    }

    public function anonymize(string $content): AnonymizedContent
    {
        $hidden = [];
        $anonymized = (string) preg_replace_callback(HiddenData::PATTERN, function (array $tag) use (&$hidden): string {
            $placeholder = $this->placeholder($tag[0]);
            $hidden[$placeholder] = $tag[2];

            return $placeholder;
        }, $content);

        return new AnonymizedContent($anonymized, $hidden);
    }

    /**
     * Restores the hidden tags of the given contents whose placeholders occur in the text.
     */
    public function deanonymize(string $text, string ...$sources): string
    {
        return strtr($text, $this->tags($sources));
    }

    /**
     * Lists the strings in the text that look like placeholders but match no hidden tag of the given contents.
     *
     * @return list<string>
     */
    public function unresolved(string $text, string ...$sources): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $text, $matches);

        return array_values(array_diff(array_unique($matches[0]), array_keys($this->tags($sources))));
    }

    /**
     * @param list<string> $sources
     *
     * @return array<string, string> hidden tags keyed by their placeholders
     */
    private function tags(array $sources): array
    {
        $tags = [];

        foreach ($sources as $source) {
            preg_match_all(HiddenData::PATTERN, $source, $matches);

            foreach ($matches[0] as $tag) {
                $tags[$this->placeholder($tag)] = $tag;
            }
        }

        return $tags;
    }

    private function placeholder(string $tag): string
    {
        return hash_hmac('md5', $tag, $this->key);
    }
}
