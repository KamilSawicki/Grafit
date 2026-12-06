<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\Note;
use App\Entity\NoteRevision;
use App\Entity\UserCss;
use App\Enum\SystemConfigKey;
use Doctrine\ORM\EntityManagerInterface;

class NotePrintData
{
    public function __construct(
        private readonly SystemConfigStore $config,
        private readonly EntityManagerInterface $em,
    ) {}

    /**
     * @return array{anonymous: bool, censored: bool, attachmentIds: list<int>, title: string, content: string, css: list<string>, author: ?string, updatedAt: ?\DateTimeImmutable}
     */
    public function for(Note $note, bool $anonymous, ?bool $censored = null, ?NoteRevision $revision = null): array
    {
        $censored ??= $anonymous;
        $content = $revision?->content ?? $note->content;
        $userCss = $this->em->getRepository(UserCss::class)->findOneBy(['user' => $note->user]);

        return [
            'anonymous' => $anonymous,
            'censored' => $censored,
            'attachmentIds' => $this->attachmentIds($note, $content),
            'title' => $note->title,
            'content' => $censored ? HiddenData::censor($content) : $content,
            'css' => [$this->config->get(SystemConfigKey::SystemCss) ?? '', $userCss->css ?? '', $revision?->css ?? $note->css],
            'author' => $anonymous ? null : $note->user->getName(),
            'updatedAt' => $anonymous ? null : ($revision?->createdAt ?? $note->updatedAt),
        ];
    }

    /**
     * @return list<int>
     */
    private function attachmentIds(Note $note, string $content): array
    {
        $ids = AttachmentStore::referencedIds($content);

        if ($ids === []) {
            return [];
        }

        $attachments = $this->em->getRepository(Attachment::class)->findBy(['id' => $ids, 'user' => $note->user]);

        return array_map(static fn (Attachment $attachment) => $attachment->id, $attachments);
    }
}
