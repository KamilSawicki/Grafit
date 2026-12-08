<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\AnonymizedContent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class Anonymizer
{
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

    public function deanonymize(string $text, string $original): string
    {
        preg_match_all(HiddenData::PATTERN, $original, $tags);
        $placeholders = array_map($this->placeholder(...), $tags[0]);

        return strtr($text, array_combine($placeholders, $tags[0]));
    }

    private function placeholder(string $tag): string
    {
        return hash_hmac('md5', $tag, $this->key);
    }
}
