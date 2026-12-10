<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Code\FileAnalysis;

/**
 * Puerto de análisis estático de código fuente.
 */
interface CodeAnalyzerInterface
{
    public function supports(string $path): bool;

    public function analyze(string $path, string $contents): FileAnalysis;
}
