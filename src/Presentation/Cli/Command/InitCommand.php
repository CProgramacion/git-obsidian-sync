<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Command;

use App\Application\Dto\InitRequest;
use App\Application\Service\ProjectContextResolver;
use App\Application\UseCase\InitializeProjectUseCase;
use App\Presentation\Cli\PathNormalizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'init', description: 'Crea .git-obsidian.json y prepara las carpetas de la bóveda')]
final class InitCommand extends AbstractProjectCommand
{
    public function __construct(
        private readonly InitializeProjectUseCase $useCase,
        ProjectContextResolver $contexts,
        PathNormalizer $paths,
    ) {
        parent::__construct($contexts, $paths);
    }

    protected function configure(): void
    {
        $this
            ->addRepositoryOptions()
            ->addOption(
                'project',
                null,
                InputOption::VALUE_REQUIRED,
                'Nombre del proyecto en la bóveda (por defecto, la carpeta del repositorio)',
            )
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Sobrescribe una configuración existente')
            ->setHelp(<<<'HELP'
                Enlaza un repositorio con tu bóveda de Obsidian:

                  <info>git-obsidian init --vault=~/Obsidian/MiBoveda</info>
                  <info>git-obsidian init --repo=/ruta/proyecto --vault=/ruta/boveda --project="Mi App"</info>

                Crea <comment>.git-obsidian.json</comment> (rutas, carpetas ignoradas y reglas de agrupación de
                módulos), lo añade a .git/info/exclude y crea las carpetas Proyectos/, Bitacoras/,
                Borradores/, Inbox/ y Notas-Procesadas/ en la bóveda.
                HELP);
    }

    protected function handle(InputInterface $input, SymfonyStyle $io): int
    {
        $vault = $this->stringOption($input, 'vault');
        $repository = $this->stringOption($input, 'repo');

        $result = $this->useCase->execute(new InitRequest(
            $repository === null ? $this->paths->workingDirectory() : $this->paths->absolute($repository),
            $vault === null ? '' : $this->paths->absolute($vault),
            $this->stringOption($input, 'project'),
            (bool) $input->getOption('force'),
        ));

        $config = $result->config;
        $io->title('git-obsidian · init');
        $io->success('Configuración creada en ' . $result->configPath);

        $io->table(['Clave', 'Valor'], [
            ['Proyecto', $config->projectName],
            ['Repositorio', $config->repositoryPath],
            ['Bóveda', $config->vaultPath],
            ['Carpetas ignoradas', implode(', ', $config->ignoredPaths)],
            ['Reglas de módulos', implode("\n", $config->moduleRules)],
            ['Ignorado localmente', $result->excludedLocally ? 'sí (.git/info/exclude)' : 'ya estaba ignorado'],
        ]);

        if ($result->createdFolders !== []) {
            $io->section('Carpetas creadas en la bóveda');
            $io->listing($result->createdFolders);
        }

        $io->section(sprintf('Módulos detectados (%d commits analizados)', $result->commitsAnalyzed));
        if ($result->detectedModules === []) {
            $io->text('Todavía no se detectan módulos: se agruparán a medida que haya commits.');
        } else {
            $io->listing($result->detectedModules);
        }

        $io->note('Siguiente paso: ejecuta "git-obsidian sync" para documentar los módulos en Obsidian.');

        return self::SUCCESS;
    }
}
