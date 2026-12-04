<?php

declare(strict_types=1);

namespace App\Entity\Utils;

interface AuditableInterface
{
    public ?string $createdBy { get; set; }

    public ?string $updatedBy { get; set; }
}
