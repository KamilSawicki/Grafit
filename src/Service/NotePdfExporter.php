<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class NotePdfExporter
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
        #[Autowire(env: 'PDF_RENDER_BASE_URL')]
        private readonly string $baseUrl,
        #[Autowire(env: 'CHROMIUM_BINARY')]
        private readonly string $chromium,
        #[Autowire(env: 'CHROMIUM_HOST_RULES')]
        private readonly string $hostRules,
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

        $filesystem = new Filesystem();
        $profile = $filesystem->tempnam(sys_get_temp_dir(), 'chromium-');
        $filesystem->remove($profile);
        $pdf = $filesystem->tempnam(sys_get_temp_dir(), 'note-', '.pdf');

        try {
            (new Process(array_filter([
                $this->chromium,
                '--headless',
                '--no-sandbox',
                '--disable-gpu',
                '--disable-dev-shm-usage',
                '--no-pdf-header-footer',
                '--virtual-time-budget=10000',
                '--user-data-dir='.$profile,
                $this->hostRules !== '' ? '--host-resolver-rules='.$this->hostRules : null,
                '--print-to-pdf='.$pdf,
                $url,
            ]), timeout: 60))->mustRun();
        } catch (\Throwable $exception) {
            $filesystem->remove($pdf);
            throw $exception;
        } finally {
            $filesystem->remove($profile);
        }

        if (filesize($pdf) === 0) {
            $filesystem->remove($pdf);
            throw new \RuntimeException('Chromium did not produce a PDF.');
        }

        return $pdf;
    }
}
