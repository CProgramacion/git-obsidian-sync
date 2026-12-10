<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Debt\DebtReport;

final readonly class AuditResult
{
    /**
     * @param array<string, DebtReport> $perModule
     * @param list<NoteWriteResult> $notes
     */
    public function __construct(
        public DebtReport $report,
        public array $perModule,
        public DebtReport $unassigned,
        public array $notes,
        public int $filesAudited,
        public string $scope,
    ) {
    }
}
