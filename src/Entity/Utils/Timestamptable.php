<?php

namespace App\Entity\Utils;

use Doctrine\ORM\Mapping as ORM;

trait Timestamptable {
    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column]
    public \DateTimeImmutable $updatedAt;
}
