<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Note\WriteOutcome;

final readonly class SyncResult
{
    /**
     * @param list<ModuleSyncResult> $modules
     */
    public function __construct(
        public string $revision,
        public int $commitsAnalyzed,
        public array $modules,
        public int $unassignedCommits,
        public string $indexPath,
        public WriteOutcome $indexOutcome,
    ) {
    }

    public function changedNotes(): int
    {
        return count(array_filter($this->modules, static fn (ModuleSyncResult $m): bool => $m->outcome->changed()))
            + ($this->indexOutcome->changed() ? 1 : 0);
    }
}
