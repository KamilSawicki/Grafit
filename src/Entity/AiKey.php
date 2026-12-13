<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AiProvider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * API key of an LLM provider: a user's own one or, without a user, the system one.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ai_keys')]
#[ORM\UniqueConstraint(fields: ['user'])]
class AiKey
{
    #[ORM\Column]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    public int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?User $user = null;

    #[ORM\Column(enumType: AiProvider::class)]
    public AiProvider $provider;

    #[ORM\Column(length: 100)]
    public string $model;

    #[ORM\Column(type: Types::TEXT)]
    public string $secret;

    #[ORM\Column(length: 4)]
    public string $hint;
}
