<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Process\Process;

/**
 * Ejecuta el binario real bin/git-obsidian en un subproceso, como lo haría un usuario.
 */
final class CliRunner
{
    public static function binary(): string
    {
        return dirname(__DIR__, 2) . '/bin/git-obsidian';
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    public static function run(array $arguments, ?string $workingDirectory = null, array $environment = []): CliResult
    {
        $process = new Process(
            [PHP_BINARY, self::binary(), ...$arguments, '--no-ansi', '--no-interaction'],
            $workingDirectory,
            ['GIT_OBSIDIAN_TZ' => date_default_timezone_get(), 'COLUMNS' => '160', ...$environment],
        );
        $process->setTimeout(180);
        $process->run();

        return new CliResult($process->getExitCode() ?? 1, $process->getOutput(), $process->getErrorOutput());
    }
}
