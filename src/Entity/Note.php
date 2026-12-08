<?php

namespace App\Entity;

use App\Entity\Utils\Auditable;
use App\Entity\Utils\AuditableInterface;
use App\Entity\Utils\Timestamptable;
use App\Entity\Utils\TimestamptableInterface;
use App\Entity\Utils\UserFk;
use App\Entity\Utils\UserFkInterface;
use App\Enum\AiAccess;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

#[ORM\Entity]
#[ORM\Table(name: 'notes')]
#[ORM\UniqueConstraint(name: 'UNIQ_NOTES_USER_NUMBER', columns: ['user_id', 'number'])]
class Note implements AuditableInterface, TimestamptableInterface, UserFkInterface
{
    use Timestamptable, Auditable, UserFk;

    public const string KEY_PREFIX = 'N-';

    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\Column]
    public int $number;

    #[ORM\ManyToOne(inversedBy: 'subs')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Note $parent = null;

    #[ORM\OneToMany(self::class, mappedBy: 'parent')]
    public Collection $subs;

    /**
     * @var Collection<int, Note>
     */
    #[ORM\ManyToMany(self::class)]
    #[ORM\JoinTable(name: 'notes_relations')]
    #[ORM\JoinColumn(name: 'note_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'related_id', onDelete: 'CASCADE')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $related;

    #[ORM\Column]
    public string $title;

    #[ORM\Column(type: Types::TEXT)]
    public string $content;

    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    public string $css = '';

    #[ORM\Column]
    public string $hash;

    #[ORM\Column]
    public bool $autosave = false;

    #[ORM\Column(enumType: AiAccess::class, options: ['default' => 'full'])]
    public AiAccess $aiAccess = AiAccess::Full;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    public int $version = 1;

    public function __construct()
    {
        $this->subs = new ArrayCollection();
        $this->related = new ArrayCollection();
    }

    public function key(): string
    {
        return self::KEY_PREFIX.$this->number;
    }

    public function contentHash(): string
    {
        return md5((string) json_encode([$this->content, $this->css]));
    }
}
