<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Command;

use App\Application\Dto\SyncRequest;
use App\Application\Service\ProjectContextResolver;
use App\Application\UseCase\SyncModuleUseCase;
use App\Domain\Note\WriteOutcome;
use App\Presentation\Cli\Output\SymfonyProgressReporter;
use App\Presentation\Cli\PathNormalizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sync',
    description: 'Documenta cada módulo en Obsidian: resumen, inventario, mapa Mermaid y conceptos',
)]
final class SyncCommand extends AbstractProjectCommand
{
    public function __construct(
        private readonly SyncModuleUseCase $useCase,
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
                'since',
                null,
                InputOption::VALUE_REQUIRED,
                'Solo commits desde esta fecha ("2026-01-01", "2 weeks ago")',
            )
            ->addOption('branch', null, InputOption::VALUE_REQUIRED, 'Rama a documentar (por defecto, la actual)')
            ->addOption('module', null, InputOption::VALUE_REQUIRED, 'Sincroniza solo este módulo')
            ->setHelp(<<<'HELP'
                Agrupa los commits por módulo (rutas, scopes de Conventional Commits, co-cambios y nombres)
                y genera <comment><Bóveda>/Proyectos/<Proyecto>/<Módulo>.md</comment> con frontmatter YAML,
                resumen funcional, inventario técnico, mapa de arquitectura Mermaid y [[WikiLinks]].

                Es idempotente: solo reescribe los bloques AUTO-GENERATED y respeta tus notas manuales.

                  <info>git-obsidian sync</info>
                  <info>git-obsidian sync --module=Respel --branch=develop --since="1 month ago"</info>
                HELP);
    }

    protected function handle(InputInterface $input, SymfonyStyle $io): int
    {
        $context = $this->context($input);
        $io->title(sprintf('git-obsidian · sync · %s', $context->config->projectName));

        $result = $this->useCase->execute(new SyncRequest(
            $context,
            $this->stringOption($input, 'since'),
            $this->stringOption($input, 'branch'),
            $this->stringOption($input, 'module'),
        ), new SymfonyProgressReporter($io));

        if ($result->modules === []) {
            $io->warning(sprintf(
                'No se detectaron módulos en %d commits de "%s". Revisa las reglas de "modules" en '
                    . '.git-obsidian.json.',
                $result->commitsAnalyzed,
                $result->revision,
            ));
        } else {
            $rows = [];
            foreach ($result->modules as $module) {
                $rows[] = [
                    $module->module,
                    $this->outcomeLabel($module->outcome),
                    $module->commits,
                    $module->files,
                    sprintf('%d nodos / %d aristas', $module->diagramNodes, $module->diagramEdges),
                    $module->notePath,
                ];
            }
            $io->table(['Módulo', 'Nota', 'Commits', 'Archivos', 'Mapa Mermaid', 'Ruta en la bóveda'], $rows);
        }

        foreach ($result->modules as $module) {
            if ($module->outcome === WriteOutcome::Conflict) {
                $io->warning(sprintf(
                    '%s no se actualizó: tiene marcadores AUTO-GENERATED desbalanceados o un frontmatter YAML '
                        . 'inválido.',
                    $module->notePath,
                ));
            }
        }

        if ($result->unassignedCommits > 0) {
            $io->note(
                sprintf(
                    '%d commits no se asociaron a ningún módulo (ver %s).',
                    $result->unassignedCommits,
                    $result->indexPath,
                ),
            );
        }

        $io->success(sprintf(
            '%d commits analizados en "%s" · %d notas modificadas · índice %s',
            $result->commitsAnalyzed,
            $result->revision,
            $result->changedNotes(),
            $result->indexOutcome->label(),
        ));

        return self::SUCCESS;
    }
}
