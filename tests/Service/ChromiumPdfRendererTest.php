<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ChromiumPdfRenderer;
use HeadlessChromium\Exception\OperationTimedOut;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;

final class ChromiumPdfRendererTest extends TestCase
{
    public function testWaitsUntilThePageIsReady(): void
    {
        $pdf = $this->renderer(10_000)->render('file://'.realpath(__DIR__.'/../fixtures/delayed-ready.html'));

        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function testFailsWhenThePageNeverGetsReady(): void
    {
        $this->expectException(OperationTimedOut::class);

        $this->renderer(1_000)->render('file://'.realpath(__DIR__.'/../fixtures/never-ready.html'));
    }

    private function renderer(int $timeout): ChromiumPdfRenderer
    {
        $chromium = (new ExecutableFinder())->find($_SERVER['CHROMIUM_BINARY'] ?? 'chromium-browser');

        if ($chromium === null) {
            self::markTestSkipped('Chromium is not installed.');
        }

        return new ChromiumPdfRenderer($chromium, '', $timeout);
    }
}
