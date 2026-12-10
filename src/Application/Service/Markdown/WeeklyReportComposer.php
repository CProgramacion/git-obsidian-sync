<?php

declare(strict_types=1);

namespace App\Application\Service\Markdown;

use App\Application\Config\ProjectConfig;
use App\Application\Service\VaultLayout;
use App\Domain\Note\AutoSection;
use App\Domain\Note\NoteDocument;
use App\Domain\Report\ReportEntry;
use App\Domain\Report\WeeklyReport;
use App\Domain\Shared\SpanishCalendar;
use App\Domain\Shared\Text;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Redacta el reporte de avance en español no técnico, agrupado por día y módulo,
 * con un bloque de texto plano listo para copiar en bitácoras.
 *
 * Cada proyecto escribe su propia sección (reporte-<proyecto>), así varios repositorios
 * pueden compartir la misma nota semanal sin pisarse.
 */
final readonly class WeeklyReportComposer
{
    public const VOLATILE_KEYS = ['generated_at'];

    /**
     * Grupo => [sustantivo singular, sustantivo plural, verbo singular, verbo plural].
     */
    private const GROUP_LABELS = [
        'funcionalidades' => ['nueva funcionalidad', 'nuevas funcionalidades', 'se incorporó', 'se incorporaron'],
        'correcciones' => ['incidencia', 'incidencias', 'se resolvió', 'se resolvieron'],
        'mejoras' => ['mejora interna', 'mejoras internas', 'se realizó', 'se realizaron'],
        'documentacion' => [
            'actualización de documentación',
            'actualizaciones de documentación',
            'se hizo',
            'se hicieron',
        ],
        'otros' => ['otro cambio', 'otros cambios', 'se registró', 'se registraron'],
    ];

    public static function sectionKey(ProjectConfig $config): string
    {
        return 'reporte-' . $config->projectSlug();
    }

    public function compose(ProjectConfig $config, WeeklyReport $report, DateTimeImmutable $now): NoteDocument
    {
        $range = $report->range();
        $title = 'Reporte de avance: ' . SpanishCalendar::rangeLabel($range->start(), $range->end());

        $content = implode("\n\n", [
            '## Proyecto ' . $config->projectName,
            "### Resumen ejecutivo\n\n" . $this->executiveSummary($report),
            "### Detalle por día\n\n" . $this->dailyDetail($report),
            "### Texto listo para copiar\n\n```text\n" . $this->plainText($report) . "\n```",
        ]);

        return new NoteDocument(
            (new VaultLayout($config))->reportNote($range),
            $title,
            [
                'title' => $title,
                'type' => 'reporte-semanal',
                'period_start' => $range->start()->format('Y-m-d'),
                'period_end' => $range->end()->format('Y-m-d'),
                'generated_at' => $now->format(DateTimeInterface::ATOM),
                'tags' => ['bitacora', 'reporte-semanal'],
            ],
            [new AutoSection(self::sectionKey($config), $content)],
            "## Notas manuales\n\n> Añade aquí comentarios para tu equipo: se conservan al regenerar el reporte.\n",
            self::VOLATILE_KEYS,
        );
    }

    public function executiveSummary(WeeklyReport $report): string
    {
        $range = $report->range();
        $period = 'Entre ' . SpanishCalendar::betweenLabel($range->start(), $range->end());

        if ($report->isEmpty()) {
            return $period . ' no se registraron cambios en el repositorio.';
        }

        $activity = $report->moduleActivity();
        $modules = array_map('strval', array_keys($activity));
        $count = $report->commitCount();

        $sentences = [sprintf(
            '%s %s **%d %s** en **%d %s** (%s).',
            $period,
            $count === 1 ? 'se registró' : 'se registraron',
            $count,
            Text::pluralize($count, 'cambio', 'cambios'),
            count($modules),
            Text::pluralize(count($modules), 'módulo', 'módulos'),
            Text::joinList($modules),
        )];

        $groups = [];
        foreach ($report->countByGroup() as $group => $total) {
            if ($total > 0 && isset(self::GROUP_LABELS[$group])) {
                [$singular, $plural, $verbSingular, $verbPlural] = self::GROUP_LABELS[$group];
                $groups[] = sprintf(
                    '%s **%d %s**',
                    $total === 1 ? $verbSingular : $verbPlural,
                    $total,
                    $total === 1 ? $singular : $plural,
                );
            }
        }
        if ($groups !== []) {
            $sentences[] = Text::ucfirst(Text::joinList($groups)) . '.';
        }

        $busiestModule = $modules[0];
        $busiestDay = $report->busiestDay();
        $sentences[] = sprintf(
            'El módulo con más actividad fue **%s** (%d %s)%s.',
            $busiestModule,
            $activity[$busiestModule],
            Text::pluralize($activity[$busiestModule], 'cambio', 'cambios'),
            $busiestDay === null
                ? ''
                : ' y el día de mayor actividad fue el ' . SpanishCalendar::dayWithName($busiestDay),
        );

        $summary = implode(' ', $sentences);

        $highlights = $report->highlights();
        if ($highlights !== []) {
            $summary .= "\n\n**Logros destacados:**\n\n" . implode("\n", array_map(
                fn (ReportEntry $e): string => sprintf('- **%s:** %s', $e->module, $this->describe($e)),
                $highlights,
            ));
        }

        return $summary;
    }

    public function dailyDetail(WeeklyReport $report): string
    {
        $byDay = $report->byDayAndModule();
        $range = $report->range();
        $showEmptyWeekdays = $range->lengthInDays() <= 7;
        $blocks = [];

        foreach ($range->days() as $day) {
            $key = $day->format('Y-m-d');
            $modules = $byDay[$key] ?? [];
            $isWeekday = (int) $day->format('N') <= 5;

            if ($modules === [] && !($showEmptyWeekdays && $isWeekday)) {
                continue;
            }

            $lines = ['#### ' . Text::ucfirst(SpanishCalendar::dayWithName($day)), ''];
            if ($modules === []) {
                $lines[] = '_Sin actividad registrada._';
                $blocks[] = implode("\n", $lines);
                continue;
            }

            foreach ($modules as $module => $entries) {
                $lines[] = '- **' . $module . '**';
                foreach ($this->describeEntries($entries) as $line) {
                    $lines[] = '  - ' . $line;
                }
            }

            $blocks[] = implode("\n", $lines);
        }

        return $blocks === [] ? '_Sin actividad registrada en el periodo._' : implode("\n\n", $blocks);
    }

    public function plainText(WeeklyReport $report): string
    {
        $range = $report->range();
        $lines = [
            sprintf(
                '%s – %s',
                Text::ucfirst(SpanishCalendar::rangeLabel($range->start(), $range->end())),
                $report->project(),
            ),
        ];

        if ($report->isEmpty()) {
            $lines[] = 'Sin cambios registrados en el periodo.';

            return implode("\n", $lines);
        }

        $byModule = [];
        foreach ($report->entries() as $entry) {
            $byModule[$entry->module][] = $entry;
        }
        uksort($byModule, static fn (string $a, string $b): int => WeeklyReport::compareModules($a, $b));

        foreach ($byModule as $module => $entries) {
            $descriptions = [];
            $minor = 0;
            usort($entries, static fn (ReportEntry $a, ReportEntry $b): int => [$a->category->priority(), $a->moment]
                <=> [$b->category->priority(), $b->moment]);

            foreach ($entries as $entry) {
                if ($entry->noise) {
                    $minor++;
                    continue;
                }
                $descriptions[mb_strtolower($entry->description)] = rtrim(trim($entry->description), '.');
            }

            if ($minor > 0) {
                $descriptions[] = $minor === 1 ? '1 ajuste menor' : sprintf('%d ajustes menores', $minor);
            }

            $lines[] = sprintf('- %s: %s.', $module, rtrim(implode('; ', $descriptions), '.'));
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<ReportEntry> $entries
     * @return list<string>
     */
    private function describeEntries(array $entries): array
    {
        $lines = [];
        $seen = [];
        $minor = 0;

        foreach ($entries as $entry) {
            if ($entry->noise) {
                $minor++;
                continue;
            }

            $key = $entry->category->value . '|' . mb_strtolower($entry->description);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $lines[] = sprintf('%s: %s', $entry->category->label(), $this->describe($entry));
        }

        if ($minor > 0) {
            $lines[] = sprintf('Ajustes menores (%d %s).', $minor, Text::pluralize($minor, 'cambio', 'cambios'));
        }

        return $lines;
    }

    private function describe(ReportEntry $entry): string
    {
        $text = Markdown::sentence(Markdown::inline($entry->description));

        return $entry->breaking ? $text . ' **(cambio importante)**' : $text;
    }
}
