<?php

declare(strict_types=1);

namespace App\Domain\Debt\Rule;

use App\Domain\Code\FileAnalysis;
use App\Domain\Debt\AuditContext;
use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtRule;
use App\Domain\Debt\DebtSeverity;

/**
 * Métodos y funciones con complejidad ciclomática por encima del umbral (10 por defecto).
 */
final readonly class HighComplexityRule implements DebtRule
{
    public function evaluate(FileAnalysis $file, AuditContext $context): array
    {
        $max = $context->thresholds->maxComplexity;
        $items = [];

        foreach ($file->types as $type) {
            foreach ($type->methods as $method) {
                if ($method->complexity > $max) {
                    $items[] = $this->item(
                        $file,
                        $type->name . '::' . $method->name,
                        $method->startLine,
                        $method->complexity,
                        $max,
                    );
                }
            }
        }

        foreach ($file->functions as $function) {
            if ($function->complexity > $max) {
                $items[] = $this->item($file, $function->name, $function->startLine, $function->complexity, $max);
            }
        }

        return $items;
    }

    private function item(FileAnalysis $file, string $symbol, int $line, int $complexity, int $max): DebtItem
    {
        return new DebtItem(
            DebtCategory::HighComplexity,
            $complexity > 2 * $max ? DebtSeverity::Critical : DebtSeverity::High,
            $file->path,
            $line,
            sprintf('`%s()` tiene complejidad ciclomática %d (máximo recomendado: %d).', $symbol, $complexity, $max),
            'Reduce las ramas con cláusulas de guarda, polimorfismo o tablas de decisión.',
            $symbol,
            'complejidad',
        );
    }
}
