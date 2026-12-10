<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Config\ProjectContext;
use App\Application\Dto\ReportRequest;
use App\Application\Exception\InvalidRequestException;
use App\Application\UseCase\GenerateWeeklyReportUseCase;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryGitRepository;
use Tests\Support\InMemoryVault;

function reportContext(): ProjectContext
{
    return new ProjectContext(
        '/repos/demo',
        '/boveda',
        ProjectConfig::defaults('/repos/demo', '/boveda', 'demo'),
        true,
    );
}

describe('GenerateWeeklyReportUseCase', function (): void {
    it('reporta de lunes a viernes de la semana actual por defecto', function (): void {
        $git = (new InMemoryGitRepository())
            ->commit('feat(respel): registro', '2026-12-07T10:00:00+00:00', ['app/Modules/Respel/A.php'])
            ->commit('fix(respel): peso', '2026-12-09T10:00:00+00:00', ['app/Modules/Respel/A.php'], 'Luis Gómez')
            ->commit('feat(respel): antiguo', '2026-11-20T10:00:00+00:00', ['app/Modules/Respel/B.php']);
        $vault = new InMemoryVault();

        $result = (new GenerateWeeklyReportUseCase($git, $vault, FixedClock::at('2026-12-10T15:00:00+00:00')))
            ->execute(new ReportRequest(reportContext()));

        expect($result->notePath)->toBe('Bitacoras/Reporte-2026-12-07.md')
            ->and($result->report->commitCount())->toBe(2)
            ->and($result->report->range()->end()->format('Y-m-d'))->toBe('2026-12-11')
            ->and($result->plainText)->toContain('Respel: registro; peso')
            ->and($git->queries[0]->allBranches)->toBeTrue()
            ->and($git->queries[0]->since)->toBe('2026-09-08')
            ->and(array_keys($vault->documents))->toBe(['Bitacoras/Reporte-2026-12-07.md']);
    });

    it('acepta rangos explícitos y filtra por autor', function (): void {
        $git = (new InMemoryGitRepository())
            ->commit('feat(respel): a', '2026-12-01T10:00:00+00:00', ['app/Modules/Respel/A.php'])
            ->commit('feat(respel): b', '2026-12-02T10:00:00+00:00', ['app/Modules/Respel/A.php'], 'Luis Gómez');
        $useCase = new GenerateWeeklyReportUseCase($git, new InMemoryVault(), FixedClock::at('2026-12-10'));

        $explicit = $useCase->execute(new ReportRequest(reportContext(), '2026-12-01', '2026-12-02', 'luis'));
        $fromOnly = $useCase->execute(new ReportRequest(reportContext(), '2026-12-01'));
        $toOnly = $useCase->execute(new ReportRequest(reportContext(), null, '2026-12-02'));

        expect($explicit->report->commitCount())->toBe(1)
            ->and($explicit->report->authors())->toBe(['Luis Gómez'])
            ->and($fromOnly->report->range()->end()->format('Y-m-d'))->toBe('2026-12-07')
            ->and($toOnly->report->range()->start()->format('Y-m-d'))->toBe('2026-11-26');
    });

    it('rechaza fechas inválidas con un mensaje claro', function (): void {
        $useCase = new GenerateWeeklyReportUseCase(
            new InMemoryGitRepository(),
            new InMemoryVault(),
            FixedClock::at('2026-12-10'),
        );

        expect(fn () => $useCase->execute(new ReportRequest(reportContext(), '07/12/2026')))
            ->toThrow(InvalidRequestException::class, 'AAAA-MM-DD');
    });
});
