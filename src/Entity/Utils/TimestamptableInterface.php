<?php

declare(strict_types=1);

namespace App\Entity\Utils;

interface TimestamptableInterface
{
    public \DateTimeImmutable $createdAt { get; set; }

    public \DateTimeImmutable $updatedAt { get; set; }
}
