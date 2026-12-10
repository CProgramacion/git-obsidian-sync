<?php

declare(strict_types=1);

use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use App\Domain\Module\ModuleGroupingPolicy;
use App\Domain\Module\ModuleResolver;
use App\Domain\Report\WeeklyReport;
use App\Domain\Time\DateRange;

function reportCommit(string $hash, string $date, string $subject, string $path): Commit
{
    return new Commit(
        CommitHash::fromString($hash),
        'Ana',
        'ana@example.com',
        new DateTimeImmutable($date),
        $subject,
        '',
        [new FileChange($path, ChangeType::Modified)],
    );
}

describe('WeeklyReport', function (): void {
    it('agrupa por día y módulo, excluye lo de fuera del periodo y deja General al final', function (): void {
        $commits = [
            reportCommit('aaaaaaa', '2026-12-07T09:00:00+00:00', 'feat(respel): registro', 'app/Modules/Respel/A.php'),
            reportCommit('bbbbbbb', '2026-12-07T15:00:00+00:00', 'fix(respel): peso', 'app/Modules/Respel/B.php'),
            reportCommit('ccccccc', '2026-12-09T11:00:00+00:00', 'docs: readme', 'README.md'),
            reportCommit('ddddddd', '2026-12-09T12:00:00+00:00', 'feat(usuarios): alta', 'app/Modules/Usuarios/U.php'),
            reportCommit('eeeeeee', '2026-12-09T13:00:00+00:00', 'wip', 'app/Modules/Usuarios/U.php'),
            reportCommit('fffffff', '2026-11-20T12:00:00+00:00', 'feat(respel): antiguo', 'app/Modules/Respel/C.php'),
        ];
        $range = DateRange::fromStrings('2026-12-07', '2026-12-11', new DateTimeZone('UTC'));
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group($commits);

        $report = WeeklyReport::build('demo', $range, $commits, $grouping);
        $days = $report->byDayAndModule();

        expect($report->commitCount())->toBe(5)
            ->and(array_keys($days))->toBe(['2026-12-07', '2026-12-09'])
            ->and(array_keys($days['2026-12-09']))->toBe(['Usuarios', 'General'])
            ->and($report->moduleActivity())->toBe(['Respel' => 2, 'Usuarios' => 2, 'General' => 1])
            ->and($report->countByGroup())
            ->toBe(['funcionalidades' => 2, 'correcciones' => 1, 'mejoras' => 0, 'documentacion' => 1, 'otros' => 1])
            ->and($report->busiestDay()?->format('Y-m-d'))->toBe('2026-12-09')
            ->and($report->authors())->toBe(['Ana'])
            ->and(array_map(static fn ($e): string => $e->description, $report->highlights()))
            ->toBe(['registro', 'alta', 'peso'])
            ->and($report->project())->toBe('demo');
    });

    it('un periodo sin commits es un reporte vacío', function (): void {
        $range = DateRange::fromStrings('2026-12-07', '2026-12-11', new DateTimeZone('UTC'));
        $report = WeeklyReport::build(
            'demo',
            $range,
            [],
            (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([]),
        );

        expect($report->isEmpty())->toBeTrue()
            ->and($report->busiestDay())->toBeNull()
            ->and($report->highlights())->toBe([]);
    });
});
