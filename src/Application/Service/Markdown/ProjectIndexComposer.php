<?php

declare(strict_types=1);

namespace App\Application\Service\Markdown;

use App\Application\Config\ProjectConfig;
use App\Application\Service\VaultLayout;
use App\Domain\Debt\DebtReport;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Module\ModuleGrouping;
use App\Domain\Module\ModuleName;
use App\Domain\Note\AutoSection;
use App\Domain\Note\NoteDocument;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Nota índice del proyecto (Map of Content): módulos, actividad sin módulo y radar global de deuda.
 */
final readonly class ProjectIndexComposer
{
    public const SECTION_KEY = 'indice';

    private const MAX_UNASSIGNED = 10;

    public function __construct(private DebtRadarComposer $radar = new DebtRadarComposer())
    {
    }

    public function compose(
        ProjectConfig $config,
        ModuleGrouping $grouping,
        DateTimeImmutable $now,
        string $revision,
    ): NoteDocument {
        $layout = new VaultLayout($config);
        $rows = [];
        foreach ($grouping->modules() as $module) {
            $rows[] = [
                sprintf(
                    '[[%s|%s]]',
                    VaultLayout::linkTarget($layout->moduleNote($module->name())),
                    $module->name()->humanized(),
                ),
                $module->status($now)->value,
                (string) $module->commitCount(),
                $module->lastActivity()?->format('Y-m-d') ?? '—',
            ];
        }

        $content = ["## Módulos", ''];
        $content[] = $rows === []
            ? '_Aún no se detectaron módulos. Revisa las reglas de agrupación en `.git-obsidian.json`._'
            : Markdown::table(['Módulo', 'Estado', 'Commits', 'Último cambio'], $rows);

        $unassigned = $grouping->unassigned();
        $content[] = '';
        $content[] = '## Actividad sin módulo';
        $content[] = '';
        if ($unassigned === []) {
            $content[] = sprintf(
                'Todos los commits analizados de la rama %s están asociados a un módulo.',
                Markdown::code($revision),
            );
        } else {
            $content[] = sprintf(
                '%d commits no pudieron asociarse a ningún módulo. Los más recientes:',
                count($unassigned),
            );
            $content[] = '';
            $recent = array_slice(array_reverse($unassigned), 0, self::MAX_UNASSIGNED);
            foreach ($recent as $commit) {
                $content[] = sprintf(
                    '- %s %s %s',
                    $commit->authoredAt()->format('Y-m-d'),
                    Markdown::code($commit->hash()->short()),
                    Markdown::inline($commit->subject()),
                );
            }
        }

        if ($grouping->sharedPaths() !== []) {
            $content[] = '';
            $content[] = '## Archivos transversales';
            $content[] = '';
            $content[] = 'Archivos modificados por muchos módulos sin un dueño claro:';
            $content[] = '';
            foreach ($grouping->sharedPaths() as $path) {
                $content[] = '- ' . Markdown::code($path);
            }
        }

        return new NoteDocument(
            $layout->indexNote(),
            'Índice de ' . $config->projectName,
            $this->frontmatter($config) + [
                'last_sync' => $now->format(DateTimeInterface::ATOM),
                'modules_count' => $grouping->count(),
                'branch' => $revision,
            ],
            [new AutoSection(self::SECTION_KEY, implode("\n", $content))],
            NoteDocument::DEFAULT_MANUAL_TEMPLATE,
            ['last_sync'],
        );
    }

    /**
     * Radar global de deuda: resumen por módulo y checklist de los archivos sin módulo.
     *
     * @param array<string, DebtReport> $perModule nombre de módulo => hallazgos
     * @param list<string> $checkedIds
     */
    public function radar(
        ProjectConfig $config,
        array $perModule,
        DebtReport $unassigned,
        string $scope,
        array $checkedIds,
        DateTimeImmutable $now,
    ): NoteDocument {
        $layout = new VaultLayout($config);
        $lines = [DebtRadarComposer::HEADING, '', 'Alcance auditado: ' . $scope, ''];

        $rows = [];
        $total = 0;
        foreach ($perModule as $module => $report) {
            $counts = $report->countBySeverity();
            $total += $report->count();
            $rows[] = [
                sprintf(
                    '[[%s|%s]]',
                    VaultLayout::linkTarget($layout->moduleNote(ModuleName::fromString($module))),
                    $module,
                ),
                ...array_map(
                    static fn (DebtSeverity $s): string => (string) ($counts[$s->value] ?? 0),
                    DebtSeverity::ordered(),
                ),
                (string) $report->count(),
            ];
        }

        if ($rows !== []) {
            $headers = ['Módulo'];
            foreach (DebtSeverity::ordered() as $severity) {
                $headers[] = $severity->icon() . ' ' . $severity->label();
            }
            $headers[] = 'Total';
            $lines[] = Markdown::table($headers, $rows);
            $lines[] = '';
        }

        $lines[] = '### Archivos sin módulo';
        $lines[] = '';
        $lines[] = $unassigned->isEmpty()
            ? '_Sin hallazgos fuera de los módulos._'
            : $this->radar->checklist($unassigned, $checkedIds);

        return new NoteDocument(
            $layout->indexNote(),
            'Índice de ' . $config->projectName,
            $this->frontmatter($config) + [
                'last_audit' => $now->format(DateTimeInterface::ATOM),
                'debt_open' => $total + $unassigned->count(),
            ],
            [new AutoSection(DebtRadarComposer::SECTION_KEY, implode("\n", $lines))],
            NoteDocument::DEFAULT_MANUAL_TEMPLATE,
            ['last_audit'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function frontmatter(ProjectConfig $config): array
    {
        return [
            'title' => 'Índice de ' . $config->projectName,
            'project' => $config->projectName,
            'type' => 'indice-proyecto',
            'tags' => ['indice', 'proyecto/' . $config->projectSlug()],
        ];
    }
}
