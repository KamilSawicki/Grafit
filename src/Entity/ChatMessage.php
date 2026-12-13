<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ChatRole;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notes_chat_messages')]
class ChatMessage
{
    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Note $note;

    #[ORM\Column(enumType: ChatRole::class)]
    public ChatRole $role;

    #[ORM\Column(type: Types::TEXT)]
    public string $content;

    #[ORM\Column(length: 100, nullable: true)]
    public ?string $model = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;
}
