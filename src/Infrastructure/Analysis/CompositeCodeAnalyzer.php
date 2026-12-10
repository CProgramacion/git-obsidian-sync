<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis;

use App\Application\Port\CodeAnalyzerInterface;
use App\Domain\Code\FileAnalysis;

/**
 * Delegación por tipo de archivo: PHP (AST), TypeScript/JavaScript (regex) y SQL (regex).
 */
final readonly class CompositeCodeAnalyzer implements CodeAnalyzerInterface
{
    /**
     * @param list<CodeAnalyzerInterface> $analyzers
     */
    public function __construct(private array $analyzers)
    {
    }

    public static function withDefaultAnalyzers(): self
    {
        return new self([
            new PhpAstCodeAnalyzer(),
            new TypeScriptRegexAnalyzer(),
            new SqlRegexAnalyzer(),
        ]);
    }

    public function supports(string $path): bool
    {
        return $this->analyzerFor($path) !== null;
    }

    public function analyze(string $path, string $contents): FileAnalysis
    {
        return $this->analyzerFor($path)?->analyze($path, $contents) ?? FileAnalysis::empty($path);
    }

    private function analyzerFor(string $path): ?CodeAnalyzerInterface
    {
        foreach ($this->analyzers as $analyzer) {
            if ($analyzer->supports($path)) {
                return $analyzer;
            }
        }

        return null;
    }
}
