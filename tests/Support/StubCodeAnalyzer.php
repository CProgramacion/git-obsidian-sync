<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Port\CodeAnalyzerInterface;
use App\Domain\Code\FileAnalysis;

/**
 * Analizador de pruebas: devuelve análisis preparados de antemano por ruta.
 */
final class StubCodeAnalyzer implements CodeAnalyzerInterface
{
    /** @var list<string> */
    public array $analyzed = [];

    /**
     * @param array<string, FileAnalysis> $analyses
     */
    public function __construct(private array $analyses = [])
    {
    }

    public function supports(string $path): bool
    {
        return isset($this->analyses[$path]) || preg_match('/\.(php|tsx?|jsx?|sql)$/', $path) === 1;
    }

    public function analyze(string $path, string $contents): FileAnalysis
    {
        $this->analyzed[] = $path;

        return $this->analyses[$path] ?? FileAnalysis::empty($path);
    }
}
