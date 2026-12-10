<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Git\ChangeCategory;
use App\Domain\Git\CommitHash;
use DateTimeImmutable;

/**
 * Un commit tal como aparece en el reporte, ya asociado a un módulo.
 */
final readonly class ReportEntry
{
    public function __construct(
        public CommitHash $hash,
        public DateTimeImmutable $moment,
        public string $module,
        public ChangeCategory $category,
        public string $description,
        public string $author,
        public bool $noise = false,
        public bool $breaking = false,
    ) {
    }
}
