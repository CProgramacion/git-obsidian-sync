<?php

declare(strict_types=1);

namespace App\Application\Port;

/**
 * Criterios para leer el historial de commits.
 */
final readonly class CommitQuery
{
    public function __construct(
        public ?string $since = null,
        public ?string $until = null,
        public ?string $revision = null,
        public bool $allBranches = false,
        public ?int $maxCount = null,
    ) {
    }
}
