<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Exception\ConfigurationException;

describe('ProjectConfig', function (): void {
    it('crea una configuración por defecto con el nombre de la carpeta', function (): void {
        $config = ProjectConfig::defaults('C:\\proyectos\\mi-app\\', '/home/ana/Obsidian/');

        expect($config->repositoryPath)->toBe('C:/proyectos/mi-app')
            ->and($config->vaultPath)->toBe('/home/ana/Obsidian')
            ->and($config->projectName)->toBe('mi-app')
            ->and($config->ignoredPaths)->toContain('vendor', 'node_modules', '.git')
            ->and($config->moduleRules)->toContain('app/Modules/{module}/**')
            ->and($config->inboxFolders)->toBe(['Borradores', 'Inbox'])
            ->and($config->projectSlug())->toBe('mi-app');
    });

    it('serializa y deserializa sin perder datos', function (): void {
        $config = ProjectConfig::defaults('/repos/app', '/boveda', 'Mi App');
        $restored = ProjectConfig::fromArray($config->toArray());

        expect($restored->toArray())->toBe($config->toArray())
            ->and($config->toArray()['version'])->toBe(1)
            ->and($config->toArray()['folders'])->toBe([
                'projects' => 'Proyectos',
                'reports' => 'Bitacoras',
                'inbox' => ['Borradores', 'Inbox'],
                'processed' => 'Notas-Procesadas',
            ]);
    });

    it('aplica valores por defecto a las secciones ausentes', function (): void {
        $config = ProjectConfig::fromArray(['repository' => '/r/demo', 'vault' => '/v']);

        expect($config->projectName)->toBe('demo')
            ->and($config->maxMethodLines)->toBe(35)
            ->and($config->maxComplexity)->toBe(10)
            ->and($config->auditThresholds()->maxMethodLines)->toBe(35)
            ->and($config->groupingPolicy()->rules)->not->toBeEmpty();
    });

    it('rechaza configuraciones inválidas con mensajes claros', function (array $data, string $message): void {
        expect(fn () => ProjectConfig::fromArray($data, 'cfg.json'))
            ->toThrow(ConfigurationException::class, $message);
    })->with([
        'sin repositorio' => [['vault' => '/v'], '"repository" debe ser un texto no vacío'],
        'reglas no lista' => [
            ['repository' => '/r', 'vault' => '/v', 'modules' => ['rules' => 'x']],
            '"rules" debe ser una lista',
        ],
        'regla sin marcador' => [
            ['repository' => '/r', 'vault' => '/v', 'modules' => ['rules' => ['app/**']]],
            'marcador {module}',
        ],
        'umbral negativo' => [
            ['repository' => '/r', 'vault' => '/v', 'audit' => ['max_method_lines' => -1]],
            'entero positivo',
        ],
        'booleano' => [
            ['repository' => '/r', 'vault' => '/v', 'modules' => ['infer_from_structure' => 'sí']],
            'true o false',
        ],
        'sección' => [['repository' => '/r', 'vault' => '/v', 'folders' => 'x'], '"folders" debe ser un objeto'],
    ]);

    it('es inmutable al cambiar bóveda o repositorio', function (): void {
        $config = ProjectConfig::defaults('/r', '/v');
        $other = $config->withVault('/otra')->withRepository('/repo2');

        expect($config->vaultPath)->toBe('/v')
            ->and($other->vaultPath)->toBe('/otra')
            ->and($other->repositoryPath)->toBe('/repo2')
            ->and($other->projectName)->toBe($config->projectName);
    });
});
