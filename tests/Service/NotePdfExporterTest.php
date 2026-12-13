<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Note;
use App\Service\NotePdfExporter;
use App\Service\PdfRenderer;
use App\Tests\Double\FakePdfRenderer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class NotePdfExporterTest extends KernelTestCase
{
    public function testRendersSignedPrintUrlToPdf(): void
    {
        $pdf = $this->exporter(new FakePdfRenderer())->export($this->note(), anonymous: true);

        try {
            $content = (string) file_get_contents($pdf);
            self::assertStringStartsWith('%PDF-fake http://app.test:8080/print/note/42?', $content);

            $url = substr($content, \strlen('%PDF-fake '));
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            self::assertSame('1', $query['anonymous']);
            self::assertTrue(static::getContainer()->get(UriSigner::class)->checkRequest(Request::create($url)));
        } finally {
            unlink($pdf);
        }
    }

    public function testFailsWhenTheRendererReturnsNoPdf(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Chromium did not produce a PDF.');

        $this->exporter(new class implements PdfRenderer {
            public function render(string $url): string
            {
                return '';
            }
        })->export($this->note(), anonymous: false);
    }

    private function exporter(PdfRenderer $renderer): NotePdfExporter
    {
        $container = static::getContainer();

        return new NotePdfExporter(
            $container->get(UrlGeneratorInterface::class),
            $container->get(UriSigner::class),
            $renderer,
            'http://app.test:8080/',
        );
    }

    private function note(): Note
    {
        $note = new Note();
        $note->id = 42;

        return $note;
    }
}
