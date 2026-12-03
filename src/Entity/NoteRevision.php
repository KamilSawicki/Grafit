<?php

namespace App\Entity;

use App\Entity\Utils\Auditable;
use App\Entity\Utils\AuditableInterface;
use App\Entity\Utils\Timestamptable;
use App\Entity\Utils\TimestamptableInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notes_revisions')]
class NoteRevision implements AuditableInterface, TimestamptableInterface
{
    use Timestamptable, Auditable;

    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\Column(type: Types::TEXT)]
    public string $content;

    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    public string $css = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Note $note;
}
