<?php

declare(strict_types=1);

namespace App\Application\Service\Markdown;

use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtReport;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Shared\Text;

/**
 * Redacta la sección "## Radar de Deuda Técnica" como checklist de Obsidian ordenado por severidad.
 * Cada tarea lleva un ID de bloque (^debt-xxxxxxxx) para conservar las casillas que marque el usuario.
 */
final readonly class DebtRadarComposer
{
    public const SECTION_KEY = 'radar-deuda';
    public const HEADING = '## Radar de Deuda Técnica';

    /**
     * @param list<string> $checkedIds IDs de bloque que el usuario ya marcó como resueltos
     */
    public function compose(DebtReport $report, string $scope, array $checkedIds = []): string
    {
        $lines = [self::HEADING, ''];

        if ($report->isEmpty()) {
            $lines[] = Markdown::callout('success', 'Sin deuda técnica detectada', ['Alcance auditado: ' . $scope]);

            return implode("\n", $lines);
        }

        $lines[] = Markdown::callout('warning', $this->summary($report), [
            'Alcance auditado: ' . $scope,
            'Marca las tareas resueltas: su estado se conserva en la próxima auditoría.',
        ]);
        $lines[] = '';
        $lines[] = $this->checklist($report, $checkedIds);

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $checkedIds
     */
    public function checklist(DebtReport $report, array $checkedIds = []): string
    {
        $checked = array_fill_keys($checkedIds, true);

        return implode("\n", array_map(
            fn (DebtItem $item): string => $this->line($item, isset($checked[$item->blockId()])),
            $report->items(),
        ));
    }

    public function summary(DebtReport $report): string
    {
        $parts = [];
        foreach ($report->countBySeverity() as $severity => $count) {
            if ($count > 0) {
                $label = mb_strtolower(DebtSeverity::from($severity)->label());
                $parts[] = sprintf(
                    '%s %d %s',
                    DebtSeverity::from($severity)->icon(),
                    $count,
                    $count === 1 ? $label : $label . 's',
                );
            }
        }

        return sprintf(
            '%d %s · %s',
            $report->count(),
            Text::pluralize($report->count(), 'hallazgo', 'hallazgos'),
            implode(' · ', $parts),
        );
    }

    private function line(DebtItem $item, bool $checked): string
    {
        return sprintf(
            '- [%s] %s **%s** · %s: %s %s — _%s_ ^%s',
            $checked ? 'x' : ' ',
            $item->severity->icon(),
            $item->severity->label(),
            $item->category->label(),
            Markdown::inline($item->message),
            Markdown::code($item->location()),
            $item->suggestion,
            $item->blockId(),
        );
    }
}
