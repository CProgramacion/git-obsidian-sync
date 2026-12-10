<?php

declare(strict_types=1);

namespace App\Application\UseCase;

use App\Application\Config\ProjectConfig;
use App\Application\Dto\InitRequest;
use App\Application\Dto\InitResult;
use App\Application\Exception\ConfigurationException;
use App\Application\Exception\InvalidRequestException;
use App\Application\Exception\RepositoryNotFoundException;
use App\Application\Port\CommitQuery;
use App\Application\Port\ConfigRepositoryInterface;
use App\Application\Port\GitRepositoryInterface;
use App\Application\Port\VaultWriterInterface;
use App\Application\Service\VaultLayout;
use App\Domain\Module\ModuleResolver;

/**
 * Crea .git-obsidian.json, prepara las carpetas de la bóveda y muestra los módulos detectados.
 */
final readonly class InitializeProjectUseCase
{
    public function __construct(
        private GitRepositoryInterface $git,
        private ConfigRepositoryInterface $configs,
        private VaultWriterInterface $vault,
    ) {
    }

    public function execute(InitRequest $request): InitResult
    {
        if (trim($request->vaultPath) === '') {
            throw InvalidRequestException::because(
                'Indica la ruta de la bóveda de Obsidian con --vault=/ruta/boveda.',
            );
        }

        if (!$this->git->isRepository($request->repositoryPath)) {
            throw RepositoryNotFoundException::at($request->repositoryPath);
        }

        $root = $this->git->topLevel($request->repositoryPath);
        if ($this->configs->exists($root) && !$request->force) {
            throw ConfigurationException::alreadyExists($this->configs->pathFor($root));
        }

        $config = ProjectConfig::defaults($root, $request->vaultPath, $request->projectName);
        $configPath = $this->configs->save($root, $config);

        $created = [];
        $this->vault->ensureFolder($config->vaultPath, '');
        foreach ((new VaultLayout($config))->baseFolders() as $folder) {
            if ($this->vault->ensureFolder($config->vaultPath, $folder)) {
                $created[] = $folder;
            }
        }

        $excluded = $this->git->addLocalExclude($root, ProjectConfig::FILE_NAME);
        $commits = $this->git->hasCommits($root) ? $this->git->log($root, new CommitQuery()) : [];
        $grouping = (new ModuleResolver($config->groupingPolicy()))->group($commits);

        return new InitResult($configPath, $config, $created, $excluded, $grouping->names(), count($commits));
    }
}
