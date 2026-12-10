<?php

declare(strict_types=1);

namespace App\Domain\Module;

/**
 * Filtro de rutas ignoradas con semántica similar a .gitignore:
 * - un patrón sin "/" (p. ej. "vendor" o "*.lock") se compara con cada segmento de la ruta;
 * - un patrón con "/" (p. ej. "bootstrap/cache") se compara con la ruta completa desde la raíz.
 */
final readonly class PathFilter
{
    /**
     * @param list<string> $patterns
     */
    private function __construct(private array $patterns)
    {
    }

    /**
     * @param list<string> $patterns
     */
    public static function fromPatterns(array $patterns): self
    {
        $normalized = [];
        foreach ($patterns as $pattern) {
            $pattern = trim(str_replace('\\', '/', $pattern));
            $pattern = trim($pattern, '/');
            if ($pattern !== '') {
                $normalized[$pattern] = true;
            }
        }

        return new self(array_keys($normalized));
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @return list<string>
     */
    public function patterns(): array
    {
        return $this->patterns;
    }

    public function isIgnored(string $path): bool
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $segments = explode('/', $path);

        foreach ($this->patterns as $pattern) {
            if (!str_contains($pattern, '/')) {
                foreach ($segments as $segment) {
                    if (fnmatch($pattern, $segment)) {
                        return true;
                    }
                }

                continue;
            }

            if ($path === $pattern || str_starts_with($path, $pattern . '/') || fnmatch($pattern, $path)) {
                return true;
            }
        }

        return false;
    }
}
