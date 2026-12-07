<?php

namespace App\Tests\Service;

use App\Service\AppVersion;
use PHPUnit\Framework\TestCase;

final class AppVersionTest extends TestCase
{
    public function testShortensCommitFromBuild(): void
    {
        $version = new AppVersion('261207', '0b41a25c3d8e9f0a1b2c3d4e5f60718293a4b5c6', '2026-12-07T08:15:00Z');

        self::assertSame(
            ['version' => '261207', 'commit' => '0b41a25', 'buildDate' => '2026-12-07T08:15:00Z'],
            $version->toArray(),
        );
    }

    public function testFallsBackToDevWithoutBuildInfo(): void
    {
        $version = new AppVersion('', '', '');

        self::assertSame(['version' => 'dev', 'commit' => null, 'buildDate' => null], $version->toArray());
    }
}
