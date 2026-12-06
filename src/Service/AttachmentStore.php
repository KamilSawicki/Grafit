<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\AttachmentContent;
use App\Entity\Note;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class AttachmentStore
{
    public const array MIME_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'];
    public const string MAX_SIZE = '15M';

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {}

    public function store(Note $note, UploadedFile $file): Attachment
    {
        return $this->storeContent(
            $note->user,
            $note,
            (string) file_get_contents($file->getPathname()),
            mb_substr($file->getClientOriginalName(), 0, 255) ?: 'image',
            (string) $file->getMimeType(),
        );
    }

    public function storeContent(User $user, ?Note $note, string $content, string $filename, string $mimeType): Attachment
    {
        $attachment = new Attachment();
        $attachment->user = $user;
        $attachment->note = $note;
        $attachment->filename = $filename;
        $attachment->mimeType = $mimeType;
        $attachment->size = \strlen($content);
        $attachment->sha256 = hash('sha256', $content);
        $attachment->createdAt = new \DateTimeImmutable();

        $this->em->persist($attachment);
        $this->em->persist(new AttachmentContent($attachment, $content));
        $this->em->flush();

        return $attachment;
    }

    public function response(Attachment $attachment, Request $request): Response
    {
        $response = new Response(null, Response::HTTP_OK, [
            'Content-Type' => $attachment->mimeType,
            'Content-Disposition' => \sprintf("inline; filename*=UTF-8''%s", rawurlencode($attachment->filename)),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
        $response->setEtag($attachment->sha256);
        $response->setPrivate();
        $response->setMaxAge(31536000);
        $response->setImmutable();

        if ($response->isNotModified($request)) {
            return $response;
        }

        $stored = $this->em->find(AttachmentContent::class, $attachment->id)?->content;

        return $response->setContent(\is_resource($stored) ? (string) stream_get_contents($stored) : (string) $stored);
    }

    /**
     * @return list<int>
     */
    public static function referencedIds(string $content): array
    {
        preg_match_all('#(?<![\w/])/attachments/(\d+)\b#', $content, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }
}
