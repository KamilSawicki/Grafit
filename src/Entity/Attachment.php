<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Utils\UserFk;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'attachments')]
class Attachment
{
    use UserFk;

    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Note $note = null;

    #[ORM\Column]
    public string $filename;

    #[ORM\Column(length: 100)]
    public string $mimeType;

    #[ORM\Column]
    public int $size;

    #[ORM\Column(length: 64)]
    public string $sha256;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;
}
