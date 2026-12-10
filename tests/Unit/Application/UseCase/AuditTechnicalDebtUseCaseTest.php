<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Config\ProjectContext;
use App\Application\Dto\AuditRequest;
use App\Application\Exception\ModuleNotFoundException;
use App\Application\Service\Markdown\DebtRadarComposer;
use App\Application\UseCase\AuditTechnicalDebtUseCase;
use App\Domain\Code\CodeMarker;
use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\MarkerType;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Domain\Debt\DebtSeverity;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryGitRepository;
use Tests\Support\InMemoryVault;
use Tests\Support\StubCodeAnalyzer;

/**
 * @return array{0: InMemoryGitRepository, 1: StubCodeAnalyzer, 2: ProjectContext}
 */
function auditSetup(): array
{
    $controller = 'app/Modules/Respel/Http/RespelController.php';
    $useCase = 'app/Modules/Respel/Application/RegistrarUseCase.php';

    $git = (new InMemoryGitRepository())
        ->commit('feat(respel): x', date('Y-m-d\TH:i:sP', strtotime('-2 days')), [$controller, $useCase])
        ->file($controller)
        ->file($useCase)
        ->file('tests/Unit/RegistrarUseCaseTest.php', '<?php // prueba de RegistrarUseCase')
        ->workingTreeChange('src/Suelto.php');

    $analyzer = new StubCodeAnalyzer([
        $controller => new FileAnalysis($controller, Language::Php, types: [
            new TypeDefinition(
                'RespelController',
                'App\\RespelController',
                TypeKind::ClassType,
                methods: [new MethodInfo('index', Visibility::Public)],
            ),
        ], markers: [new CodeMarker(MarkerType::Todo, 4, 'paginar')], dataAccesses: [
            new DataAccess(DataAccessKind::DbFacade, 9, 'DB::table()', ['t']),
        ]),
        $useCase => new FileAnalysis($useCase, Language::Php, types: [
            new TypeDefinition(
                'RegistrarUseCase',
                'App\\RegistrarUseCase',
                TypeKind::ClassType,
                methods: [new MethodInfo('execute', Visibility::Public)],
            ),
        ]),
        'src/Suelto.php' => new FileAnalysis(
            'src/Suelto.php',
            Language::Php,
            markers: [new CodeMarker(MarkerType::Fixme, 1, 'roto')],
        ),
    ]);

    $config = ProjectConfig::defaults('/repos/demo', '/boveda', 'demo');

    return [$git, $analyzer, new ProjectContext('/repos/demo', '/boveda', $config, true)];
}

describe('AuditTechnicalDebtUseCase', function (): void {
    it('audita archivos nuevos o modificados y publica radares por módulo', function (): void {
        [$git, $analyzer, $context] = auditSetup();
        $vault = new InMemoryVault();

        $clock = FixedClock::at('2026-12-10T12:00:00+00:00');
        $result = (new AuditTechnicalDebtUseCase($git, $analyzer, $vault, $vault, $clock))
            ->execute(new AuditRequest($context));

        $respel = $vault->documents['Proyectos/demo/Respel.md'];
        $radar = $respel->section(DebtRadarComposer::SECTION_KEY)->content ?? '';

        expect($result->filesAudited)->toBe(3)
            ->and($result->report->highestSeverity())->toBe(DebtSeverity::Critical)
            ->and(array_keys($result->perModule))->toBe(['Respel'])
            ->and($result->unassigned->count())->toBe(1)
            ->and($radar)->toContain('## Radar de Deuda Técnica')
            ->and($radar)->toContain('🔴 **Crítica** · Violación de capas')
            ->and($radar)->not->toContain('RegistrarUseCase` no tiene')
            ->and($respel->frontmatter['debt_open'])->toBe(3)
            ->and($respel->volatileKeys)->toBe(['last_audit'])
            ->and($vault->documents['Proyectos/demo/_Indice.md']->section('radar-deuda')?->content)
            ->toContain('FIXME «roto»')
            ->and(array_map(static fn ($n): string => $n->label, $result->notes))
            ->toBe(['Respel', 'Índice del proyecto']);
    });

    it('conserva las casillas marcadas por el usuario', function (): void {
        [$git, $analyzer, $context] = auditSetup();
        $vault = new InMemoryVault();
        $useCase = new AuditTechnicalDebtUseCase($git, $analyzer, $vault, $vault, FixedClock::at('2026-12-10'));

        $first = $useCase->execute(new AuditRequest($context));
        $todo = array_values(
            array_filter(
                $first->perModule['Respel']->items(),
                static fn ($i): bool => str_contains($i->message, 'TODO'),
            ),
        )[0];
        $vault->seed('Proyectos/demo/Respel.md', '- [x] tarea hecha ^' . $todo->blockId());

        $useCase->execute(new AuditRequest($context));
        $note = $vault->documents['Proyectos/demo/Respel.md'];

        expect($note->section(DebtRadarComposer::SECTION_KEY)?->content)->toContain(
            '- [x] 🔵 **Baja** · Comentario pendiente: TODO «paginar»',
        )
            ->and($note->frontmatter['debt_open'])->toBe(2);
    });

    it('permite auditar todo el repositorio o un módulo concreto', function (): void {
        [$git, $analyzer, $context] = auditSetup();
        $vault = new InMemoryVault();
        $useCase = new AuditTechnicalDebtUseCase($git, $analyzer, $vault, $vault, FixedClock::at('2026-12-10'));

        $all = $useCase->execute(new AuditRequest($context, allFiles: true));
        $module = $useCase->execute(new AuditRequest($context, module: 'respel'));

        expect($all->scope)->toBe('todos los archivos del repositorio')
            ->and($all->filesAudited)->toBe(4)
            ->and($module->filesAudited)->toBe(2)
            ->and($module->scope)->toContain('del módulo respel')
            ->and($module->unassigned->isEmpty())->toBeTrue()
            ->and(fn () => $useCase->execute(new AuditRequest($context, module: 'Inexistente')))
            ->toThrow(ModuleNotFoundException::class);
    });
});
