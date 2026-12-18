<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\Anonymizer;
use PHPUnit\Framework\TestCase;

final class AnonymizerTest extends TestCase
{
    private const string NOTE = "Router: #[hidden](s3cr3t)(router password)\nPIN: #[hidden](1234)(card PIN)\nAgain: #[hidden](s3cr3t)(router password)";

    private const string SECRET = 'test-secret';

    public function testReplacesHiddenTagsWithTheirKeyedMd5(): void
    {
        $router = self::placeholder('#[hidden](s3cr3t)(router password)');
        $pin = self::placeholder('#[hidden](1234)(card PIN)');

        $anonymized = (new Anonymizer(self::SECRET))->anonymize(self::NOTE);

        self::assertSame("Router: $router\nPIN: $pin\nAgain: $router", $anonymized->content);
        self::assertSame([$router => 'router password', $pin => 'card PIN'], $anonymized->hidden);
        self::assertArrayNotHasKey(md5('#[hidden](1234)(card PIN)'), $anonymized->hidden);
    }

    public function testPlaceholdersDependOnTheSecret(): void
    {
        $tag = '#[hidden](1234)(card PIN)';

        self::assertNotSame(
            (new Anonymizer(self::SECRET))->anonymize($tag)->content,
            (new Anonymizer('other-secret'))->anonymize($tag)->content,
        );
    }

    public function testLeavesContentWithoutHiddenDataUnchanged(): void
    {
        $anonymized = (new Anonymizer(self::SECRET))->anonymize('Plain text with #[hidden] mentioned');

        self::assertSame('Plain text with #[hidden] mentioned', $anonymized->content);
        self::assertSame([], $anonymized->hidden);
    }

    public function testRestoresOriginalTagsInTextFromLlm(): void
    {
        $anonymizer = new Anonymizer(self::SECRET);
        [$router, $pin] = array_keys($anonymizer->anonymize(self::NOTE)->hidden);
        $unknown = self::placeholder('#[hidden](other)(not in this note)');

        $restored = $anonymizer->deanonymize("New PIN next to $pin, router $router.\nUnknown: $unknown", self::NOTE);

        self::assertSame("New PIN next to #[hidden](1234)(card PIN), router #[hidden](s3cr3t)(router password).\nUnknown: $unknown", $restored);
    }

    public function testRestoresTagsCopiedFromOtherContents(): void
    {
        $anonymizer = new Anonymizer(self::SECRET);
        $source = 'Wi-Fi: #[hidden](wifi-pass)(Wi-Fi password)';
        $wifi = $anonymizer->anonymize($source)->content;
        [$router] = array_keys($anonymizer->anonymize(self::NOTE)->hidden);

        $restored = $anonymizer->deanonymize("Router $router, $wifi", self::NOTE, $source);

        self::assertSame('Router #[hidden](s3cr3t)(router password), Wi-Fi: #[hidden](wifi-pass)(Wi-Fi password)', $restored);
    }

    public function testListsPlaceholdersWithoutSource(): void
    {
        $anonymizer = new Anonymizer(self::SECRET);
        [$router] = array_keys($anonymizer->anonymize(self::NOTE)->hidden);
        $unknown = self::placeholder('#[hidden](other)(not in this note)');
        $sha256 = hash('sha256', 'x');

        self::assertSame([$unknown], $anonymizer->unresolved("$router, $unknown, $unknown, $sha256, ".strtoupper($unknown), self::NOTE));
        self::assertSame([$router], $anonymizer->unresolved("Router $router"));
    }

    public function testRoundTripRestoresTheNote(): void
    {
        $anonymizer = new Anonymizer(self::SECRET);

        self::assertSame(self::NOTE, $anonymizer->deanonymize($anonymizer->anonymize(self::NOTE)->content, self::NOTE));
    }

    private static function placeholder(string $tag): string
    {
        return hash_hmac('md5', $tag, hash_hmac('sha256', 'hidden-data-anonymizer', self::SECRET, true));
    }
}
