<?php

declare(strict_types=1);

namespace App\Application\Config;

/**
 * Contexto resuelto de una ejecución: repositorio, bóveda y configuración efectiva.
 */
final readonly class ProjectContext
{
    public function __construct(
        public string $repositoryPath,
        public string $vaultPath,
        public ProjectConfig $config,
        public bool $configLoaded,
    ) {
    }
}
