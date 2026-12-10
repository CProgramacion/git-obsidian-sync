<?php

declare(strict_types=1);

namespace App\Domain\Debt;

use App\Domain\Code\FileAnalysis;

/**
 * Regla de auditoría (patrón Strategy): añadir una regla nueva no exige modificar el auditor (OCP).
 */
interface DebtRule
{
    /**
     * @return list<DebtItem>
     */
    public function evaluate(FileAnalysis $file, AuditContext $context): array;
}
