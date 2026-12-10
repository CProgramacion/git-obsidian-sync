<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Application\Config\ProjectConfig;

/**
 * Puerto de persistencia de la configuración del proyecto (.git-obsidian.json).
 */
interface ConfigRepositoryInterface
{
    public function pathFor(string $repository): string;

    public function exists(string $repository): bool;

    public function load(string $repository): ProjectConfig;

    /**
     * @return string ruta del archivo guardado
     */
    public function save(string $repository, ProjectConfig $config): string;
}
