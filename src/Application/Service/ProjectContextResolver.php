<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Application\Config\ProjectConfig;
use App\Application\Config\ProjectContext;
use App\Application\Exception\RepositoryNotFoundException;
use App\Application\Exception\VaultNotConfiguredException;
use App\Application\Port\ConfigRepositoryInterface;
use App\Application\Port\GitRepositoryInterface;

/**
 * Combina las opciones de la línea de comandos con .git-obsidian.json (las opciones mandan).
 */
final readonly class ProjectContextResolver
{
    public function __construct(
        private GitRepositoryInterface $git,
        private ConfigRepositoryInterface $configs,
    ) {
    }

    public function forRepository(string $repositoryPath, ?string $vaultOverride): ProjectContext
    {
        if (!$this->git->isRepository($repositoryPath)) {
            throw RepositoryNotFoundException::at($repositoryPath);
        }

        $root = $this->git->topLevel($repositoryPath);
        $loaded = $this->configs->exists($root) ? $this->configs->load($root) : null;
        $vault = $vaultOverride ?? $loaded?->vaultPath;

        if ($vault === null || trim($vault) === '') {
            throw VaultNotConfiguredException::forRepository($root);
        }

        $config = ($loaded ?? ProjectConfig::defaults($root, $vault))->withRepository($root)->withVault($vault);

        return new ProjectContext($config->repositoryPath, $config->vaultPath, $config, $loaded !== null);
    }

    /**
     * Contexto para comandos que solo necesitan la bóveda (inbox). Si se ejecuta dentro de un
     * repositorio configurado se reutilizan sus carpetas; si no, se usan las de por defecto.
     */
    public function forVault(?string $vaultOverride, ?string $repositoryPath): ProjectContext
    {
        $loaded = null;
        $root = null;

        if ($repositoryPath !== null && $this->git->isRepository($repositoryPath)) {
            $root = $this->git->topLevel($repositoryPath);
            $loaded = $this->configs->exists($root) ? $this->configs->load($root) : null;
        }

        $vault = $vaultOverride ?? $loaded?->vaultPath;
        if ($vault === null || trim($vault) === '') {
            throw VaultNotConfiguredException::withoutRepository();
        }

        $config = ($loaded ?? ProjectConfig::defaults($root ?? $vault, $vault))->withVault($vault);

        return new ProjectContext($root ?? '', $config->vaultPath, $config, $loaded !== null);
    }
}
