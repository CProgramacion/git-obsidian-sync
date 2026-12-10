<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Note\WriteOutcome;
use App\Domain\Report\WeeklyReport;

final readonly class ReportResult
{
    public function __construct(
        public WeeklyReport $report,
        public string $notePath,
        public WriteOutcome $outcome,
        public string $plainText,
    ) {
    }
}
