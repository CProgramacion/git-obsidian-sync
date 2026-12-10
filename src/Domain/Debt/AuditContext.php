<?php

declare(strict_types=1);

namespace App\Domain\Debt;

final readonly class AuditContext
{
    public function __construct(
        public AuditThresholds $thresholds = new AuditThresholds(),
        public TestIndex $tests = new TestIndex(),
    ) {
    }
}
