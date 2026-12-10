<?php

declare(strict_types=1);

namespace App\Domain\Debt;

use App\Domain\Shared\InvalidValueException;

final readonly class AuditThresholds
{
    public function __construct(
        public int $maxMethodLines = 35,
        public int $maxComplexity = 10,
    ) {
        if ($maxMethodLines < 1 || $maxComplexity < 1) {
            throw InvalidValueException::because('Los umbrales de auditoría deben ser números positivos.');
        }
    }
}
