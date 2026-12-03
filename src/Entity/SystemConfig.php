<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'system_config')]
class SystemConfig
{
    #[ORM\Id]
    #[ORM\Column(length: 100)]
    public string $key;

    #[ORM\Column(type: Types::TEXT)]
    public string $value = '';
}
