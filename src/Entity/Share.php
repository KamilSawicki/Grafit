<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ShareMode;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notes_shares')]
class Share
{
    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\Column(length: 43, unique: true)]
    public string $token;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Note $note;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?NoteRevision $revision = null;

    #[ORM\Column(enumType: ShareMode::class)]
    public ShareMode $mode;

    #[ORM\Column(options: ['default' => true])]
    public bool $censored = true;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function isActive(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt === null || $this->expiresAt > $now;
    }
}
