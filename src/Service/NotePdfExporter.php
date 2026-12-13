<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class NotePdfExporter
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
        private readonly PdfRenderer $renderer,
        #[Autowire(env: 'PDF_RENDER_BASE_URL')]
        private readonly string $baseUrl,
    ) {}

    /**
     * @return string path to a temporary PDF file, to be deleted by the caller
     */
    public function export(Note $note, bool $anonymous, ?bool $censored = null, ?NoteRevision $revision = null): string
    {
        $path = $this->urlGenerator->generate('print_note', array_filter([
            'id' => $note->id,
            'anonymous' => (int) $anonymous,
            'censored' => $censored === null ? null : (int) $censored,
            'revision' => $revision?->id,
        ], static fn ($value) => $value !== null));
        $url = $this->uriSigner->sign(rtrim($this->baseUrl, '/').$path, new \DateInterval('PT1M'));

        $content = $this->renderer->render($url);

        if (!str_starts_with($content, '%PDF-')) {
            throw new \RuntimeException('Chromium did not produce a PDF.');
        }

        $filesystem = new Filesystem();
        $pdf = $filesystem->tempnam(sys_get_temp_dir(), 'note-', '.pdf');
        $filesystem->dumpFile($pdf, $content);

        return $pdf;
    }
}
