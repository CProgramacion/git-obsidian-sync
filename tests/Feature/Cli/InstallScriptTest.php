<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Support\CliRunner;
use Tests\Support\DemoProject;
use Tests\Support\GitFixtureBuilder;

/**
 * @param list<string> $command
 * @param array<string, string> $environment
 */
function runInstaller(array $command, array $environment): Process
{
    $process = new Process($command, dirname(__DIR__, 3), $environment);
    $process->setTimeout(120);
    $process->run();

    return $process;
}

function waitForCommitCount(string $note, int $expected): bool
{
    for ($attempt = 0; $attempt < 60; $attempt++) {
        if (is_file($note) && str_contains((string) file_get_contents($note), 'commits_count: ' . $expected)) {
            return true;
        }
        usleep(250000);
    }

    return false;
}

function powershellBinary(): ?string
{
    $configured = getenv('GIT_OBSIDIAN_PWSH');

    return is_string($configured) && $configured !== '' ? $configured : (new ExecutableFinder())->find('pwsh');
}

function hookOf(GitFixtureBuilder $git): string
{
    return $git->path() . '/.git/hooks/post-commit';
}

describe('instaladores y hook post-commit', function (): void {
    it('install.sh instala un hook idempotente que sincroniza en segundo plano tras cada commit', function (): void {
        $git = DemoProject::build()->useRepositoryHooks();
        $vault = $git->root() . '/boveda';
        try {
            $env = $git->environment();
            $install = runInstaller(
                ['bash', 'install.sh', '--no-deps', '--hook-repo=' . $git->path(), '--vault=' . $vault],
                $env,
            );
            runInstaller(['bash', 'install.sh', '--no-deps', '--hook-repo=' . $git->path()], $env);
            $hook = (string) file_get_contents(hookOf($git));

            expect($install->isSuccessful())->toBeTrue($install->getErrorOutput() . $install->getOutput())
                ->and(is_file($git->path() . '/.git-obsidian.json'))->toBeTrue()
                ->and(substr_count($hook, '# >>> git-obsidian-sync >>>'))->toBe(1)
                ->and($hook)->toStartWith('#!/bin/sh')
                ->and($hook)->toContain('sync --repo=')
                ->and(is_executable(hookOf($git)))->toBeTrue();

            CliRunner::run(['sync'], $git->path(), $env);
            $note = $vault . '/Proyectos/proyecto-demo/Respel.md';
            expect((string) file_get_contents($note))->toContain('commits_count: 6');

            $git->appendToFile(DemoProject::RESPEL_ENTITY, "\n// desde el hook\n")
                ->commit('fix(respel): commit con hook');
            expect(waitForCommitCount($note, 7))->toBeTrue('El hook post-commit no actualizó la nota.');

            $remove = runInstaller(
                ['bash', 'install.sh', '--no-deps', '--hook-repo=' . $git->path(), '--remove-hook'],
                $env,
            );
            expect($remove->isSuccessful())->toBeTrue()
                ->and(file_exists(hookOf($git)))->toBeFalse();
        } finally {
            $git->cleanup();
        }
    })->skip(PHP_OS_FAMILY === 'Windows' || (new ExecutableFinder())->find('bash') === null, 'Requiere bash.');

    it('install.sh conserva el contenido previo del hook del usuario', function (): void {
        $git = DemoProject::build();
        try {
            if (!is_dir($git->path() . '/.git/hooks')) {
                mkdir($git->path() . '/.git/hooks', 0775, true);
            }
            file_put_contents(hookOf($git), "#!/bin/sh\necho \"hook del usuario\"\n");

            runInstaller(['bash', 'install.sh', '--no-deps', '--hook-repo=' . $git->path()], $git->environment());
            expect((string) file_get_contents(hookOf($git)))->toStartWith(
                "#!/bin/sh\necho \"hook del usuario\"\n\n# >>> git-obsidian-sync >>>",
            );

            runInstaller(
                ['bash', 'install.sh', '--no-deps', '--hook-repo=' . $git->path(), '--remove-hook'],
                $git->environment(),
            );
            expect((string) file_get_contents(hookOf($git)))->toBe("#!/bin/sh\necho \"hook del usuario\"\n");
        } finally {
            $git->cleanup();
        }
    })->skip(PHP_OS_FAMILY === 'Windows' || (new ExecutableFinder())->find('bash') === null, 'Requiere bash.');

    it('install.ps1 instala el mismo hook (LF, sin BOM) y lo elimina', function (): void {
        $pwsh = (string) powershellBinary();
        $git = DemoProject::build()->useRepositoryHooks();
        $vault = $git->root() . '/boveda';
        try {
            $env = $git->environment();
            $install = runInstaller(
                [
                    $pwsh,
                    '-NoLogo',
                    '-NoProfile',
                    '-File',
                    'install.ps1',
                    '-NoDeps',
                    '-HookRepo',
                    $git->path(),
                    '-Vault',
                    $vault,
                ],
                $env,
            );
            runInstaller(
                [$pwsh, '-NoLogo', '-NoProfile', '-File', 'install.ps1', '-NoDeps', '-HookRepo', $git->path()],
                $env,
            );
            $hook = (string) file_get_contents(hookOf($git));

            expect($install->isSuccessful())->toBeTrue($install->getErrorOutput() . $install->getOutput())
                ->and(substr_count($hook, '# >>> git-obsidian-sync >>>'))->toBe(1)
                ->and($hook)->not->toContain("\r")
                ->and(substr($hook, 0, 3))->not->toBe("\xEF\xBB\xBF")
                ->and(is_file($git->path() . '/.git-obsidian.json'))->toBeTrue();

            CliRunner::run(['sync'], $git->path(), $env);
            $git->appendToFile(DemoProject::RESPEL_ENTITY, "\n// desde el hook de PowerShell\n")
                ->commit('fix(respel): commit con hook ps1');
            expect(waitForCommitCount($vault . '/Proyectos/proyecto-demo/Respel.md', 7))->toBeTrue();

            $remove = runInstaller(
                [
                    $pwsh,
                    '-NoLogo',
                    '-NoProfile',
                    '-File',
                    'install.ps1',
                    '-NoDeps',
                    '-HookRepo',
                    $git->path(),
                    '-RemoveHook',
                ],
                $env,
            );
            expect($remove->isSuccessful())->toBeTrue()
                ->and(file_exists(hookOf($git)))->toBeFalse();
        } finally {
            $git->cleanup();
        }
    })->skip(powershellBinary() === null, 'Requiere PowerShell (pwsh) o la variable GIT_OBSIDIAN_PWSH.');
});
