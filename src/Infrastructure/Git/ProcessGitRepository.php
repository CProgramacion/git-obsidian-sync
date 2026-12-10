<?php

declare(strict_types=1);

namespace App\Infrastructure\Git;

use App\Application\Exception\GitOperationException;
use App\Application\Exception\RepositoryNotFoundException;
use App\Application\Port\CommitQuery;
use App\Application\Port\GitRepositoryInterface;
use App\Domain\Git\FileChange;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\Process;

/**
 * Adaptador de Git basado en symfony/process: ejecuta git log, git diff, git show, git ls-files...
 *
 * Los argumentos se pasan como lista (sin shell), las revisiones se validan para impedir la
 * inyección de opciones y se usa GIT_OPTIONAL_LOCKS=0 para no competir por el índice cuando
 * la sincronización corre en segundo plano desde un hook.
 */
final readonly class ProcessGitRepository implements GitRepositoryInterface
{
    private const ENVIRONMENT = [
        'GIT_TERMINAL_PROMPT' => '0',
        'GIT_OPTIONAL_LOCKS' => '0',
        'GIT_PAGER' => 'cat',
        'PAGER' => 'cat',
        'LC_ALL' => 'C',
    ];

    public function __construct(
        private string $binary = 'git',
        private float $timeout = 300.0,
        private GitLogParser $parser = new GitLogParser(),
    ) {
    }

    public function isRepository(string $path): bool
    {
        if (!is_dir($path)) {
            return false;
        }

        $result = $this->run($path, ['rev-parse', '--is-inside-work-tree'], true);

        return $result->successful && trim($result->output) === 'true';
    }

    public function topLevel(string $path): string
    {
        $result = is_dir($path) ? $this->run($path, ['rev-parse', '--show-toplevel'], true) : null;

        if ($result === null || !$result->successful || trim($result->output) === '') {
            throw RepositoryNotFoundException::at($path);
        }

        return rtrim(str_replace('\\', '/', trim($result->output)), '/');
    }

    public function currentBranch(string $repository): ?string
    {
        $result = $this->run($repository, ['symbolic-ref', '--quiet', '--short', 'HEAD'], true);
        $branch = trim($result->output);

        return $result->successful && $branch !== '' ? $branch : null;
    }

    public function hasCommits(string $repository): bool
    {
        return $this->run($repository, ['rev-parse', '--verify', '--quiet', 'HEAD^{commit}'], true)->successful;
    }

    public function revisionExists(string $repository, string $revision): bool
    {
        $this->assertSafeRevision($revision);

        return $this->run($repository, ['rev-parse', '--verify', '--quiet', $revision . '^{commit}'], true)->successful;
    }

    public function log(string $repository, CommitQuery $query): array
    {
        $arguments = [
            'log',
            '--no-merges',
            '--no-renames',
            '--no-color',
            '--no-ext-diff',
            '--no-show-signature',
            '-z',
            '--raw',
            '--numstat',
            '--format=' . GitLogParser::FORMAT,
        ];

        if ($query->since !== null && trim($query->since) !== '') {
            $arguments[] = '--since=' . $this->dateBoundary($query->since, '00:00:00');
        }

        if ($query->until !== null && trim($query->until) !== '') {
            $arguments[] = '--until=' . $this->dateBoundary($query->until, '23:59:59');
        }

        if ($query->maxCount !== null) {
            $arguments[] = '--max-count=' . max(1, $query->maxCount);
        }

        if ($query->allBranches) {
            $arguments[] = '--branches';
        } elseif ($query->revision !== null) {
            $this->assertSafeRevision($query->revision);
            $arguments[] = '--end-of-options';
            $arguments[] = $query->revision;
        }

        $arguments[] = '--';

        return $this->parser->parse($this->run($repository, $arguments)->output);
    }

    public function listFiles(string $repository, ?string $revision = null): array
    {
        if ($revision !== null) {
            $this->assertSafeRevision($revision);
            $output = $this->run($repository, ['ls-tree', '-r', '-z', '--name-only', '--full-tree', $revision])->output;

            return $this->paths($output);
        }

        $output = $this->run($repository, ['ls-files', '-z', '--cached', '--others', '--exclude-standard'])->output;

        return array_values(array_filter(
            $this->paths($output),
            static fn (string $path): bool => is_file($repository . '/' . $path),
        ));
    }

    public function readFile(string $repository, string $path, ?string $revision = null): ?string
    {
        $path = FileChange::normalizePath($path);
        if ($path === '' || in_array('..', explode('/', $path), true)) {
            return null;
        }

        if ($revision === null) {
            $absolute = $repository . '/' . $path;
            if (!is_file($absolute) || !is_readable($absolute)) {
                return null;
            }

            $contents = file_get_contents($absolute);

            return $contents === false ? null : $contents;
        }

        $this->assertSafeRevision($revision);
        $result = $this->run($repository, ['show', '--no-color', $revision . ':' . $path], true);

        return $result->successful ? $result->output : null;
    }

    public function workingTreeChanges(string $repository): array
    {
        $diff = $this->hasCommits($repository)
            ? $this->run(
                $repository,
                ['diff', '--name-only', '-z', '--no-renames', '--no-ext-diff', 'HEAD', '--'],
                true,
            )
            : $this->run($repository, ['diff', '--cached', '--name-only', '-z', '--no-renames', '--'], true);
        $untracked = $this->run($repository, ['ls-files', '-z', '--others', '--exclude-standard'], true);

        $paths = array_unique([...$this->paths($diff->output), ...$this->paths($untracked->output)]);
        $paths = array_values(
            array_filter($paths, static fn (string $path): bool => is_file($repository . '/' . $path)),
        );
        sort($paths);

        return $paths;
    }

    public function addLocalExclude(string $repository, string $pattern): bool
    {
        $result = $this->run($repository, ['rev-parse', '--git-path', 'info/exclude'], true);
        if (!$result->successful || trim($result->output) === '') {
            return false;
        }

        $file = trim($result->output);
        if (!$this->isAbsolute($file)) {
            $file = $repository . '/' . $file;
        }

        $current = is_file($file) ? (string) file_get_contents($file) : '';
        foreach (explode("\n", str_replace("\r\n", "\n", $current)) as $line) {
            if (trim($line) === $pattern) {
                return false;
            }
        }

        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return false;
        }

        $prefix = $current === '' || str_ends_with($current, "\n") ? '' : "\n";

        return file_put_contents(
            $file,
            $prefix . "# git-obsidian-sync (configuración local)\n" . $pattern . "\n",
            FILE_APPEND,
        ) !== false;
    }

    /**
     * @param list<string> $arguments
     */
    private function run(string $cwd, array $arguments, bool $allowFailure = false): GitCommandResult
    {
        $process = new Process(
            [$this->binary, '-c', 'core.quotepath=off', '-c', 'color.ui=never', ...$arguments],
            $cwd,
            self::ENVIRONMENT,
        );
        $process->setTimeout($this->timeout);

        try {
            $process->run();
        } catch (ProcessException $exception) {
            throw GitOperationException::failed(implode(' ', $arguments), $exception->getMessage());
        }

        if (!$process->isSuccessful() && !$allowFailure) {
            throw GitOperationException::failed(implode(' ', $arguments), $process->getErrorOutput());
        }

        return new GitCommandResult($process->isSuccessful(), $process->getOutput(), $process->getErrorOutput());
    }

    /**
     * @return list<string>
     */
    private function paths(string $output): array
    {
        $paths = [];
        foreach (explode("\0", $output) as $path) {
            $path = FileChange::normalizePath($path);
            if ($path !== '') {
                $paths[$path] = true;
            }
        }

        $list = array_map('strval', array_keys($paths));
        sort($list);

        return $list;
    }

    private function assertSafeRevision(string $revision): void
    {
        if (
            $revision === ''
            || str_starts_with($revision, '-')
            || str_contains($revision, '..')
            || preg_match('#^[A-Za-z0-9._/@{}~^+\-]+$#', $revision) !== 1
        ) {
            throw GitOperationException::invalidArgument($revision);
        }
    }

    private function singleLine(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    /**
     * git interpreta "2026-12-01" con la hora actual del día; se fija el límite del día completo.
     */
    private function dateBoundary(string $value, string $time): string
    {
        $value = $this->singleLine($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value . ' ' . $time : $value;
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1;
    }
}
