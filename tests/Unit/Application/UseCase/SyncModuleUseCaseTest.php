<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Config\ProjectContext;
use App\Application\Dto\SyncRequest;
use App\Application\Exception\GitOperationException;
use App\Application\Exception\ModuleNotFoundException;
use App\Application\Service\Markdown\ModuleNoteComposer;
use App\Application\UseCase\SyncModuleUseCase;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\RouteDefinition;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Note\WriteOutcome;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryGitRepository;
use Tests\Support\InMemoryVault;
use Tests\Support\StubCodeAnalyzer;

function syncContext(): ProjectContext
{
    $config = ProjectConfig::defaults('/repos/demo', '/boveda', 'demo');

    return new ProjectContext('/repos/demo', '/boveda', $config, true);
}

/**
 * @return array{0: InMemoryGitRepository, 1: StubCodeAnalyzer}
 */
function syncFixture(): array
{
    $git = (new InMemoryGitRepository())
        ->commit(
            'feat(respel): registro',
            '2026-12-07T10:00:00+00:00',
            ['app/Modules/Respel/Http/RespelController.php', 'routes/api.php'],
        )
        ->commit('feat(usuarios): alta', '2026-12-08T10:00:00+00:00', ['app/Modules/Usuarios/UsuarioController.php'])
        ->commit('docs: readme', '2026-12-09T10:00:00+00:00', ['README.md'])
        ->file('app/Modules/Respel/Http/RespelController.php')
        ->file('app/Modules/Respel/README.md', "# Respel\n\nGestiona residuos peligrosos.\n\nMás detalles.")
        ->file('app/Modules/Usuarios/UsuarioController.php')
        ->file('routes/api.php')
        ->file('README.md', '# Demo');

    $analyzer = new StubCodeAnalyzer([
        'app/Modules/Respel/Http/RespelController.php' => new FileAnalysis('app/Modules/Respel/Http/RespelController.'
            . 'php', Language::Php, types: [
            new TypeDefinition('RespelController', 'App\\Respel\\RespelController', TypeKind::ClassType),
        ]),
        'routes/api.php' => new FileAnalysis('routes/api.php', Language::Php, routes: [
            new RouteDefinition('GET', '/api/respel', 'App\\Respel\\RespelController', 'index'),
        ]),
    ]);

    return [$git, $analyzer];
}

describe('SyncModuleUseCase', function (): void {
    it('documenta cada módulo y el índice del proyecto', function (): void {
        [$git, $analyzer] = syncFixture();
        $vault = new InMemoryVault();

        $result = (new SyncModuleUseCase($git, $analyzer, $vault, FixedClock::at('2026-12-10T12:00:00+00:00')))
            ->execute(new SyncRequest(syncContext()));

        $respel = $vault->documents['Proyectos/demo/Respel.md'];
        $content = $respel->section(ModuleNoteComposer::SECTION_KEY)->content ?? '';

        expect($result->revision)->toBe('main')
            ->and($result->commitsAnalyzed)->toBe(3)
            ->and($result->unassignedCommits)->toBe(1)
            ->and(array_map(static fn ($m): string => $m->module, $result->modules))->toBe(['Respel', 'Usuarios'])
            ->and($result->modules[0]->outcome)->toBe(WriteOutcome::Created)
            ->and($result->indexPath)->toBe('Proyectos/demo/_Indice.md')
            ->and(array_keys($vault->documents))
            ->toBe(['Proyectos/demo/Respel.md', 'Proyectos/demo/Usuarios.md', 'Proyectos/demo/_Indice.md'])
            ->and($respel->frontmatter['commits_count'])->toBe(1)
            ->and($content)->toContain('Gestiona residuos peligrosos.')
            ->and($content)->toContain('GET /api/respel')
            ->and($content)->not->toContain('Más detalles')
            ->and($analyzer->analyzed)->toContain('routes/api.php', 'app/Modules/Respel/Http/RespelController.php')
            ->and($result->changedNotes())->toBe(3);
    });

    it('filtra por módulo y valida módulos y ramas', function (): void {
        [$git, $analyzer] = syncFixture();
        $vault = new InMemoryVault();
        $useCase = new SyncModuleUseCase($git, $analyzer, $vault, FixedClock::at('2026-12-10'));

        $result = $useCase->execute(new SyncRequest(syncContext(), module: 'usuarios'));

        expect(array_map(static fn ($m): string => $m->module, $result->modules))->toBe(['Usuarios'])
            ->and(fn () => $useCase->execute(new SyncRequest(syncContext(), module: 'Facturas')))
            ->toThrow(ModuleNotFoundException::class, 'Respel, Usuarios')
            ->and(fn () => $useCase->execute(new SyncRequest(syncContext(), branch: 'no-existe')))
            ->toThrow(GitOperationException::class);
    });

    it('pasa --since y la rama a git', function (): void {
        [$git, $analyzer] = syncFixture();
        $git->file('app/Modules/Respel/Http/RespelController.php', '<?php', 'develop', false);

        (new SyncModuleUseCase($git, $analyzer, new InMemoryVault(), FixedClock::at('2026-12-10')))
            ->execute(new SyncRequest(syncContext(), since: '2 weeks ago', branch: 'develop'));

        expect($git->queries[0]->since)->toBe('2 weeks ago')
            ->and($git->queries[0]->revision)->toBe('develop');
    });

    it('funciona con repositorios sin commits', function (): void {
        $vault = new InMemoryVault();
        $clock = FixedClock::at('2026-12-10');
        $useCase = new SyncModuleUseCase(new InMemoryGitRepository(), new StubCodeAnalyzer(), $vault, $clock);
        $result = $useCase
            ->execute(new SyncRequest(syncContext()));

        expect($result->modules)->toBe([])
            ->and($result->revision)->toBe('sin commits')
            ->and(array_keys($vault->documents))->toBe(['Proyectos/demo/_Indice.md']);
    });
});
