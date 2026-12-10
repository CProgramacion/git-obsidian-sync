<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Crea repositorios Git reales y aislados en el directorio temporal del sistema (/tmp en Linux)
 * para las pruebas de integración y de extremo a extremo.
 *
 * El repositorio no hereda la configuración global del usuario (firma de commits, hooks,
 * plantillas...): usa un gitconfig vacío y un core.hooksPath propio.
 */
final class GitFixtureBuilder
{
    private string $repository;
    private string $globalConfig;
    private string $hooksPath;

    private function __construct(private readonly string $root, string $name)
    {
        $this->repository = $root . '/' . $name;
        $this->globalConfig = $root . '/gitconfig';
        $this->hooksPath = $root . '/hooks-vacios';

        foreach ([$this->repository, $this->hooksPath] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('No se pudo crear ' . $directory);
            }
        }

        file_put_contents($this->globalConfig, '');
        $this->git('init', '--quiet', '--initial-branch=main');
    }

    public static function create(string $name = 'proyecto-demo'): self
    {
        $root = sys_get_temp_dir() . '/git-obsidian-fixture-' . bin2hex(random_bytes(6));

        return new self(str_replace('\\', '/', $root), $name);
    }

    public function path(): string
    {
        return $this->repository;
    }

    /**
     * Directorio temporal que contiene el repositorio (útil para crear la bóveda al lado).
     */
    public function root(): string
    {
        return $this->root;
    }

    public function writeFile(string $path, string $contents): self
    {
        $absolute = $this->repository . '/' . ltrim($path, '/');
        $directory = dirname($absolute);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear ' . $directory);
        }

        file_put_contents($absolute, $contents);

        return $this;
    }

    public function appendToFile(string $path, string $contents): self
    {
        file_put_contents($this->repository . '/' . ltrim($path, '/'), $contents, FILE_APPEND);

        return $this;
    }

    public function deleteFile(string $path): self
    {
        $absolute = $this->repository . '/' . ltrim($path, '/');
        if (is_file($absolute)) {
            unlink($absolute);
        }

        return $this;
    }

    public function commit(
        string $message,
        ?DateTimeImmutable $date = null,
        string $author = 'Ana Pérez',
        string $email = 'ana@example.com',
    ): self {
        $this->git('add', '--all');

        $environment = [
            'GIT_AUTHOR_NAME' => $author,
            'GIT_AUTHOR_EMAIL' => $email,
            'GIT_COMMITTER_NAME' => $author,
            'GIT_COMMITTER_EMAIL' => $email,
        ];

        if ($date !== null) {
            $environment['GIT_AUTHOR_DATE'] = $date->format(DateTimeInterface::ATOM);
            $environment['GIT_COMMITTER_DATE'] = $date->format(DateTimeInterface::ATOM);
        }

        $this->runGit(['commit', '--quiet', '--allow-empty', '--no-verify', '-m', $message], $environment);

        return $this;
    }

    public function branch(string $name): self
    {
        $this->git('checkout', '--quiet', '-b', $name);

        return $this;
    }

    public function checkout(string $name): self
    {
        $this->git('checkout', '--quiet', $name);

        return $this;
    }

    /**
     * Activa los hooks del propio repositorio (.git/hooks) para probar el hook post-commit.
     */
    public function useRepositoryHooks(): self
    {
        $this->hooksPath = $this->repository . '/.git/hooks';

        return $this;
    }

    public function git(string ...$arguments): string
    {
        return $this->runGit(array_values($arguments));
    }

    /**
     * Variables de entorno que aíslan git de la configuración global del usuario.
     *
     * @return array<string, string>
     */
    public function environment(): array
    {
        return [
            'GIT_CONFIG_GLOBAL' => $this->globalConfig,
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_TERMINAL_PROMPT' => '0',
        ];
    }

    public function cleanup(): void
    {
        self::removeDirectory($this->root);
    }

    public static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }

            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                chmod($item->getPathname(), 0666);
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function runGit(array $arguments, array $environment = []): string
    {
        $process = new Process(
            [
                'git',
                '-c', 'user.name=Fixture',
                '-c', 'user.email=fixture@example.com',
                '-c', 'commit.gpgsign=false',
                '-c', 'tag.gpgsign=false',
                '-c', 'core.autocrlf=false',
                '-c', 'core.hooksPath=' . $this->hooksPath,
                ...$arguments,
            ],
            $this->repository,
            [...$this->environment(), ...$environment],
        );
        $process->setTimeout(60);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(sprintf(
                'git %s falló: %s',
                implode(' ', $arguments),
                $process->getErrorOutput() . $process->getOutput(),
            ));
        }

        return $process->getOutput();
    }
}
