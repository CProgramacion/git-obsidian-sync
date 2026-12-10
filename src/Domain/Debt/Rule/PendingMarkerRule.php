<?php

declare(strict_types=1);

namespace App\Domain\Debt\Rule;

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\MarkerType;
use App\Domain\Debt\AuditContext;
use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtRule;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Shared\Text;

/**
 * Comentarios TODO, FIXME, HACK, XXX y anotaciones @deprecated.
 */
final readonly class PendingMarkerRule implements DebtRule
{
    public function evaluate(FileAnalysis $file, AuditContext $context): array
    {
        $items = [];

        foreach ($file->markers as $marker) {
            $text = trim($marker->text);
            $quoted = $text === '' ? '' : sprintf(' «%s»', Text::truncate($text, 90));

            $items[] = new DebtItem(
                DebtCategory::PendingMarker,
                match ($marker->type) {
                    MarkerType::Fixme => DebtSeverity::High,
                    MarkerType::Hack, MarkerType::Xxx, MarkerType::Deprecated => DebtSeverity::Medium,
                    MarkerType::Todo => DebtSeverity::Low,
                },
                $file->path,
                $marker->line,
                $marker->type->value . $quoted,
                match ($marker->type) {
                    MarkerType::Fixme => 'Corrige el defecto señalado o crea una incidencia con prioridad.',
                    MarkerType::Deprecated => 'Elimina el código obsoleto o migra a su reemplazo.',
                    MarkerType::Hack, MarkerType::Xxx => 'Sustituye el atajo temporal por una solución definitiva.',
                    MarkerType::Todo => 'Resuelve el TODO o conviértelo en una tarea planificada.',
                },
                null,
                $marker->type->value . '|' . mb_strtolower($text),
            );
        }

        return $items;
    }
}
