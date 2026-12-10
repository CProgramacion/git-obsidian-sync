<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Git\ChangeCategory;
use App\Domain\Git\Commit;
use App\Domain\Module\ModuleGrouping;
use App\Domain\Time\DateRange;
use DateTimeImmutable;

/**
 * Agregado con la actividad de un periodo, agrupada por día y módulo.
 */
final readonly class WeeklyReport
{
    public const GENERAL_MODULE = 'General';

    /**
     * @param list<ReportEntry> $entries
     */
    private function __construct(
        private string $project,
        private DateRange $range,
        private array $entries,
    ) {
    }

    /**
     * @param list<Commit> $commits
     */
    public static function build(string $project, DateRange $range, array $commits, ModuleGrouping $grouping): self
    {
        $entries = [];
        $seen = [];

        foreach ($commits as $commit) {
            if (!$range->contains($commit->authoredAt()) || isset($seen[$commit->hash()->value()])) {
                continue;
            }

            $seen[$commit->hash()->value()] = true;
            $modules = [];
            foreach ($grouping->modules() as $module) {
                if ($module->hasCommit($commit)) {
                    $modules[] = $module->name()->value();
                }
            }

            foreach ($modules === [] ? [self::GENERAL_MODULE] : $modules as $module) {
                $conventional = $commit->conventional();
                $entries[] = new ReportEntry(
                    $commit->hash(),
                    $commit->authoredAt()->setTimezone($range->timezone()),
                    $module,
                    $commit->category(),
                    $conventional->description,
                    $commit->authorName(),
                    $conventional->isNoise(),
                    $conventional->breaking,
                );
            }
        }

        usort($entries, static fn (ReportEntry $a, ReportEntry $b): int => [$a->moment, $a->module, $a->hash->value()]
            <=> [$b->moment, $b->module, $b->hash->value()]);

        return new self($project, $range, $entries);
    }

    public function project(): string
    {
        return $this->project;
    }

    public function range(): DateRange
    {
        return $this->range;
    }

    /**
     * @return list<ReportEntry>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    public function commitCount(): int
    {
        return count($this->uniqueEntries());
    }

    /**
     * @return array<string, array<string, list<ReportEntry>>> fecha (Y-m-d) => módulo => entradas
     */
    public function byDayAndModule(): array
    {
        $days = [];
        foreach ($this->entries as $entry) {
            $days[$entry->moment->format('Y-m-d')][$entry->module][] = $entry;
        }

        ksort($days);
        foreach ($days as &$modules) {
            uksort($modules, static fn (string $a, string $b): int => self::compareModules($a, $b));
        }

        return $days;
    }

    /**
     * @return array<string, int> módulo => commits, de mayor a menor actividad
     */
    public function moduleActivity(): array
    {
        $activity = [];
        foreach ($this->entries as $entry) {
            $activity[$entry->module] = ($activity[$entry->module] ?? 0) + 1;
        }

        uksort($activity, static fn (string $a, string $b): int => [
            $a === self::GENERAL_MODULE ? 1 : 0,
            $activity[$b],
            $a,
        ] <=> [
            $b === self::GENERAL_MODULE ? 1 : 0,
            $activity[$a],
            $b,
        ]);

        return $activity;
    }

    /**
     * @return array<string, int> grupo de negocio (funcionalidades, correcciones...) => commits únicos
     */
    public function countByGroup(): array
    {
        $counts = ['funcionalidades' => 0, 'correcciones' => 0, 'mejoras' => 0, 'documentacion' => 0, 'otros' => 0];
        foreach ($this->uniqueEntries() as $entry) {
            $group = $entry->category->group();
            $counts[$group] = ($counts[$group] ?? 0) + 1;
        }

        return $counts;
    }

    public function busiestDay(): ?DateTimeImmutable
    {
        $counts = [];
        $dates = [];
        foreach ($this->uniqueEntries() as $entry) {
            $day = $entry->moment->format('Y-m-d');
            $counts[$day] = ($counts[$day] ?? 0) + 1;
            $dates[$day] ??= $entry->moment->setTime(0, 0);
        }

        if ($counts === []) {
            return null;
        }

        $best = (string) array_key_first($counts);
        foreach ($counts as $day => $count) {
            if ($count > $counts[$best]) {
                $best = (string) $day;
            }
        }

        return $dates[$best] ?? null;
    }

    /**
     * @return list<string>
     */
    public function authors(): array
    {
        $authors = array_values(
            array_unique(array_map(static fn (ReportEntry $e): string => $e->author, $this->entries)),
        );
        sort($authors);

        return $authors;
    }

    /**
     * Logros más relevantes para negocio: funcionalidades y correcciones sin duplicados.
     *
     * @return list<ReportEntry>
     */
    public function highlights(int $limit = 5): array
    {
        $highlights = [];
        $seen = [];

        foreach ($this->uniqueEntries() as $entry) {
            $key = mb_strtolower($entry->description);
            if (
                $entry->noise
                || isset($seen[$key])
                || !in_array($entry->category, [ChangeCategory::Feature, ChangeCategory::Fix], true)
            ) {
                continue;
            }

            $seen[$key] = true;
            $highlights[] = $entry;
        }

        usort($highlights, static fn (ReportEntry $a, ReportEntry $b): int => [$a->category->priority(), $a->moment]
            <=> [$b->category->priority(), $b->moment]);

        return array_slice($highlights, 0, $limit);
    }

    /**
     * Orden alfabético de módulos con "General" siempre al final.
     */
    public static function compareModules(string $a, string $b): int
    {
        return [$a === self::GENERAL_MODULE ? 1 : 0, $a] <=> [$b === self::GENERAL_MODULE ? 1 : 0, $b];
    }

    /**
     * @return list<ReportEntry> una entrada por commit (un commit puede tocar varios módulos)
     */
    private function uniqueEntries(): array
    {
        $unique = [];
        foreach ($this->entries as $entry) {
            $unique[$entry->hash->value()] ??= $entry;
        }

        return array_values($unique);
    }
}
