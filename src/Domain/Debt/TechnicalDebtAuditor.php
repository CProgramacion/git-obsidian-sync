<?php

declare(strict_types=1);

namespace App\Domain\Debt;

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\LayerClassifier;
use App\Domain\Debt\Rule\HighComplexityRule;
use App\Domain\Debt\Rule\LayerViolationRule;
use App\Domain\Debt\Rule\LongMethodRule;
use App\Domain\Debt\Rule\MissingTestRule;
use App\Domain\Debt\Rule\PendingMarkerRule;

/**
 * Servicio de dominio que aplica todas las reglas de deuda técnica a un conjunto de archivos.
 */
final readonly class TechnicalDebtAuditor
{
    /**
     * @param list<DebtRule> $rules
     */
    public function __construct(private array $rules)
    {
    }

    public static function withDefaultRules(LayerClassifier $classifier = new LayerClassifier()): self
    {
        return new self([
            new MissingTestRule($classifier),
            new LongMethodRule(),
            new HighComplexityRule(),
            new PendingMarkerRule(),
            new LayerViolationRule($classifier),
        ]);
    }

    /**
     * @param list<FileAnalysis> $files
     */
    public function audit(array $files, AuditContext $context): DebtReport
    {
        $items = [];

        foreach ($files as $file) {
            foreach ($this->rules as $rule) {
                foreach ($rule->evaluate($file, $context) as $item) {
                    $items[] = $item;
                }
            }
        }

        return DebtReport::fromItems($items);
    }
}
