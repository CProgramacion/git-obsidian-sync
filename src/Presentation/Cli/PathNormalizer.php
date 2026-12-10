<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

/**
 * Convierte las rutas recibidas por la línea de comandos en absolutas, expandiendo "~"
 * (que el shell no expande en --vault=~/Obsidian) y resolviendo "." y "..".
 */
final readonly class PathNormalizer
{
    public function __construct(
        private string $workingDirectory,
        private ?string $home = null,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $home = getenv('HOME');
        if ($home === false || $home === '') {
            $home = getenv('USERPROFILE');
        }

        return new self((string) getcwd(), $home === false || $home === '' ? null : $home);
    }

    public function workingDirectory(): string
    {
        return $this->normalize($this->workingDirectory);
    }

    public function absolute(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return $this->workingDirectory();
        }

        if ($this->home !== null && ($path === '~' || str_starts_with($path, '~/') || str_starts_with($path, '~\\'))) {
            $path = rtrim($this->home, '/\\') . substr($path, 1);
        }

        if (!$this->isAbsolute($path)) {
            $path = rtrim($this->workingDirectory, '/\\') . '/' . $path;
        }

        return $this->normalize($path);
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1;
    }

    private function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $prefix = '';

        if (preg_match('#^([A-Za-z]:)(/|$)#', $path, $match) === 1) {
            $prefix = $match[1];
            $path = substr($path, strlen($prefix));
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        return $prefix . '/' . implode('/', $segments);
    }
}
