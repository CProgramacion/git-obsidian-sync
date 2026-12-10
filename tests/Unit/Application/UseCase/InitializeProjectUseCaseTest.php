<?php

declare(strict_types=1);

use App\Application\Dto\InitRequest;
use App\Application\Exception\ConfigurationException;
use App\Application\Exception\InvalidRequestException;
use App\Application\Exception\RepositoryNotFoundException;
use App\Application\UseCase\InitializeProjectUseCase;
use Tests\Support\InMemoryConfigRepository;
use Tests\Support\InMemoryGitRepository;
use Tests\Support\InMemoryVault;

describe('InitializeProjectUseCase', function (): void {
    it('guarda la configuración, crea carpetas, excluye el archivo y detecta módulos', function (): void {
        $git = (new InMemoryGitRepository())
            ->commit('feat(respel): x', '2026-12-01', ['app/Modules/Respel/A.php'])
            ->commit('feat: y', '2026-12-02', ['app/Modules/Usuarios/B.php']);
        $configs = new InMemoryConfigRepository();
        $vault = new InMemoryVault();

        $result = (new InitializeProjectUseCase(
            $git,
            $configs,
            $vault,
        ))->execute(new InitRequest('/repos/demo', '/boveda', 'Demo'));

        expect($result->configPath)->toBe('/repos/demo/.git-obsidian.json')
            ->and($configs->load('/repos/demo')->projectName)->toBe('Demo')
            ->and($result->detectedModules)->toBe(['Respel', 'Usuarios'])
            ->and($result->commitsAnalyzed)->toBe(2)
            ->and($result->excludedLocally)->toBeTrue()
            ->and($git->excludes)->toBe(['.git-obsidian.json'])
            ->and($result->createdFolders)
            ->toBe(['Proyectos', 'Proyectos/Demo', 'Bitacoras', 'Borradores', 'Inbox', 'Notas-Procesadas']);
    });

    it('no sobrescribe sin --force', function (): void {
        $configs = new InMemoryConfigRepository();
        $useCase = new InitializeProjectUseCase(new InMemoryGitRepository(), $configs, new InMemoryVault());
        $useCase->execute(new InitRequest('/repos/demo', '/v1'));

        expect(
            fn () => $useCase->execute(new InitRequest('/repos/demo', '/v2')),
        )->toThrow(ConfigurationException::class, '--force');

        $useCase->execute(new InitRequest('/repos/demo', '/v2', force: true));
        expect($configs->load('/repos/demo')->vaultPath)->toBe('/v2');
    });

    it('valida repositorio y bóveda', function (): void {
        $useCase = new InitializeProjectUseCase(
            new InMemoryGitRepository(),
            new InMemoryConfigRepository(),
            new InMemoryVault(),
        );

        expect(
            fn () => $useCase->execute(new InitRequest('/no/es/repo', '/v')),
        )->toThrow(RepositoryNotFoundException::class)
            ->and(fn () => $useCase->execute(new InitRequest('/repos/demo', ' ')))
            ->toThrow(InvalidRequestException::class);
    });
});
