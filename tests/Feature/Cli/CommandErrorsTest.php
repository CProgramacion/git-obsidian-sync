<?php

declare(strict_types=1);

use Tests\Support\CliRunner;
use Tests\Support\DemoProject;
use Tests\Support\GitFixtureBuilder;
use Tests\Support\TemporaryDirectory;

describe('errores y ayuda del CLI', function (): void {
    it('lista los cinco comandos y muestra ayuda en español', function (): void {
        $list = CliRunner::run(['list']);
        $help = CliRunner::run(['help', 'sync']);

        expect($list->exitCode)->toBe(0)
            ->and($list->output)->toContain('init', 'sync', 'audit', 'report', 'inbox', 'git-obsidian 1.0.0')
            ->and($help->output)->toContain('--since', '--branch', '--module', 'AUTO-GENERATED');
    });

    it('explica qué falta cuando no hay repositorio, bóveda o configuración', function (): void {
        $plain = TemporaryDirectory::create();
        $git = GitFixtureBuilder::create();
        try {
            $git->writeFile('a.php', '<?php')->commit('feat: x');

            $noRepo = CliRunner::run(['sync'], $plain);
            $noVault = CliRunner::run(['sync'], $git->path(), $git->environment());
            $noInboxVault = CliRunner::run(['inbox'], $plain);
            $initWithoutVault = CliRunner::run(['init'], $git->path(), $git->environment());

            expect($noRepo->exitCode)->toBe(1)
                ->and($noRepo->display())->toContain('no es un repositorio Git')
                ->and($noVault->exitCode)->toBe(1)
                ->and($noVault->display())->toContain('No hay una bóveda de Obsidian configurada')
                ->and($noInboxVault->display())->toContain('--vault')
                ->and($initWithoutVault->display())->toContain('--vault=/ruta/boveda');
        } finally {
            TemporaryDirectory::remove($plain);
            $git->cleanup();
        }
    });

    it('valida opciones: módulo, rama, fechas, severidad y reinicialización', function (): void {
        $git = DemoProject::build();
        $vault = $git->root() . '/boveda';
        try {
            $env = $git->environment();
            CliRunner::run(['init', '--vault=' . $vault], $git->path(), $env);

            $repeat = CliRunner::run(['init', '--vault=' . $vault], $git->path(), $env);
            $force = CliRunner::run(
                ['init', '--vault=' . $vault, '--force', '--project=Plataforma'],
                $git->path(),
                $env,
            );
            $module = CliRunner::run(['sync', '--module=Inexistente'], $git->path(), $env);
            $branch = CliRunner::run(['sync', '--branch=--output=/tmp/x'], $git->path(), $env);
            $missingBranch = CliRunner::run(['sync', '--branch=no-existe'], $git->path(), $env);
            $date = CliRunner::run(['report', '--from=10/12/2026'], $git->path(), $env);
            $range = CliRunner::run(['report', '--from=2026-12-10', '--to=2026-12-01'], $git->path(), $env);
            $severity = CliRunner::run(['audit', '--fail-on=urgente'], $git->path(), $env);

            expect($repeat->exitCode)->toBe(1)
                ->and($repeat->display())->toContain('--force')
                ->and($force->exitCode)->toBe(0)
                ->and((string) file_get_contents($git->path() . '/.git-obsidian.json'))
                ->toContain('"project": "Plataforma"')
                ->and($module->display())->toContain('No se encontró el módulo "Inexistente"', 'Respel, Usuarios')
                ->and($branch->display())->toContain('no es válido para git')
                ->and($missingBranch->display())->toContain('no existe en el repositorio')
                ->and($date->display())->toContain('AAAA-MM-DD')
                ->and($range->display())->toContain('es posterior a')
                ->and($severity->exitCode)->toBe(1)
                ->and($severity->display())->toContain('Severidad "urgente" desconocida');
        } finally {
            $git->cleanup();
        }
    });

    it('avisa sin romperse cuando una nota tiene marcadores rotos', function (): void {
        $git = DemoProject::build();
        $vault = $git->root() . '/boveda';
        try {
            CliRunner::run(['init', '--vault=' . $vault], $git->path(), $git->environment());
            CliRunner::run(['sync'], $git->path(), $git->environment());
            $note = $vault . '/Proyectos/proyecto-demo/Respel.md';
            $broken = str_replace('<!-- AUTO-GENERATED:END -->', '', (string) file_get_contents($note));
            file_put_contents($note, $broken);

            $sync = CliRunner::run(['sync'], $git->path(), $git->environment());

            expect($sync->exitCode)->toBe(0)
                ->and($sync->display())->toContain('conflicto', 'marcadores AUTO-GENERATED desbalanceados')
                ->and((string) file_get_contents($note))->toBe($broken);
        } finally {
            $git->cleanup();
        }
    });
});
