<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\Share;
use App\Enum\ShareMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class NoteSharing
{
    private const int PDF_CACHE_LIFETIME = 7 * 24 * 3600;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NotePrintData $printData,
        private readonly NotePdfExporter $exporter,
        private readonly CacheInterface $cache,
    ) {}

    public function create(Note $note, ShareMode $mode, ?int $expiresInDays, bool $pinVersion, bool $censored): Share
    {
        $now = new \DateTimeImmutable();

        $share = new Share();
        $share->token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $share->note = $note;
        $share->mode = $mode;
        $share->censored = $censored;
        $share->createdAt = $now;
        $share->expiresAt = $expiresInDays === null ? null : $now->modify("+$expiresInDays days");
        $share->revision = $pinVersion
            ? $this->em->getRepository(NoteRevision::class)->findOneBy(['note' => $note], ['id' => 'DESC'])
            : null;

        $this->em->persist($share);
        $this->em->flush();

        return $share;
    }

    /**
     * @return list<Share>
     */
    public function activeFor(Note $note): array
    {
        $shares = $this->em->getRepository(Share::class)->findBy(['note' => $note], ['id' => 'DESC']);
        $now = new \DateTimeImmutable();

        return array_values(array_filter($shares, static fn (Share $share) => $share->isActive($now)));
    }

    public function findActive(string $token): ?Share
    {
        $share = $this->em->getRepository(Share::class)->findOneBy(['token' => $token]);

        return $share?->isActive(new \DateTimeImmutable()) ? $share : null;
    }

    /**
     * @return array{anonymous: bool, censored: bool, attachmentIds: list<int>, title: string, content: string, css: list<string>, author: ?string, updatedAt: ?\DateTimeImmutable}
     */
    public function printData(Share $share): array
    {
        return $this->printData->for($share->note, $share->mode === ShareMode::Anonymous, $share->censored, $share->revision);
    }

    /**
     * @param callable(): void $beforeRender called only when the PDF is not cached yet
     */
    public function pdf(Share $share, callable $beforeRender): string
    {
        $key = 'share_pdf_'.hash('sha256', serialize([$share->note->id, $this->printData($share)]));

        return $this->cache->get($key, function (ItemInterface $item) use ($share, $beforeRender): string {
            $beforeRender();
            $item->expiresAfter(self::PDF_CACHE_LIFETIME);

            $path = $this->exporter->export($share->note, $share->mode === ShareMode::Anonymous, $share->censored, $share->revision);

            try {
                return (string) file_get_contents($path);
            } finally {
                unlink($path);
            }
        });
    }
}
