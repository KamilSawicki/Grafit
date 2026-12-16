<?php

namespace App\Entity;

use App\Entity\Utils\Auditable;
use App\Entity\Utils\AuditableInterface;
use App\Entity\Utils\Timestamptable;
use App\Entity\Utils\TimestamptableInterface;
use App\Entity\Utils\UserFk;
use App\Entity\Utils\UserFkInterface;
use App\Enum\AiAccess;
use App\Enum\NoteType;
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

    public const string KEY_PATTERN = '/^([NT]-)([1-9]\d*)$/';
    public const string TASK_NUMBER_PATTERN = '/\[[ xX]?\]\{([1-9]\d*)\}/';

    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\Column]
    public int $number;

    #[ORM\Column(enumType: NoteType::class, options: ['default' => 'note'])]
    public NoteType $type = NoteType::Note;

    /**
     * @var array{lastTask?: int}
     */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true, 'default' => '{}'])]
    private array $params = [];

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
        return $this->type->keyPrefix().$this->number;
    }

    public function lastTask(): int
    {
        return $this->params['lastTask'] ?? 0;
    }

    public function nextTaskNumber(): int
    {
        $this->params['lastTask'] = $this->lastTask() + 1;

        return $this->params['lastTask'];
    }

    /**
     * Raises the task counter to the number reported by the editor or the highest task number in the content, never lowering it.
     */
    public function trackTasks(int $reported = 0): void
    {
        $lastTask = max([$this->lastTask(), $reported, ...self::taskNumbers($this->content)]);

        if ($lastTask !== $this->lastTask()) {
            $this->params['lastTask'] = $lastTask;
        }
    }

    /**
     * @return list<int>
     */
    public static function taskNumbers(string $content): array
    {
        preg_match_all(self::TASK_NUMBER_PATTERN, $content, $matches);

        return array_map(intval(...), $matches[1]);
    }

    public function contentHash(): string
    {
        return md5((string) json_encode([$this->content, $this->css]));
    }
}
