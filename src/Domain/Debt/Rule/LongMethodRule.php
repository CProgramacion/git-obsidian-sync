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
 * Métodos y funciones que superan el máximo de líneas recomendado (35 por defecto).
 */
final readonly class LongMethodRule implements DebtRule
{
    public function evaluate(FileAnalysis $file, AuditContext $context): array
    {
        $max = $context->thresholds->maxMethodLines;
        $items = [];

        foreach ($file->types as $type) {
            foreach ($type->methods as $method) {
                if ($method->isAbstract || $method->lineCount() <= $max) {
                    continue;
                }

                $items[] = $this->item(
                    $file,
                    $type->name . '::' . $method->name,
                    $method->startLine,
                    $method->lineCount(),
                    $max,
                );
            }
        }

        foreach ($file->functions as $function) {
            if ($function->lineCount() > $max) {
                $items[] = $this->item($file, $function->name, $function->startLine, $function->lineCount(), $max);
            }
        }

        return $items;
    }

    private function item(FileAnalysis $file, string $symbol, int $line, int $lines, int $max): DebtItem
    {
        return new DebtItem(
            DebtCategory::LongMethod,
            $lines > 2 * $max ? DebtSeverity::High : DebtSeverity::Medium,
            $file->path,
            $line,
            sprintf('`%s()` tiene %d líneas (máximo recomendado: %d).', $symbol, $lines, $max),
            'Extrae responsabilidades en métodos privados o colaboradores con nombres expresivos.',
            $symbol,
            'metodo-largo',
        );
    }
}
