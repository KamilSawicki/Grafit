<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'attachments_content')]
class AttachmentContent
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public Attachment $attachment,
        /** @var resource|string */
        #[ORM\Column(type: Types::BLOB)]
        public mixed $content,
    ) {}
}
