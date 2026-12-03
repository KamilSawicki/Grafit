<?php

declare(strict_types=1);

namespace App\Entity\Utils;

use Doctrine\ORM\Mapping as ORM;

trait Auditable
{
    #[ORM\Column]
    public ?string $createdBy = null;

    #[ORM\Column]
    public ?string $updatedBy = null;
}
