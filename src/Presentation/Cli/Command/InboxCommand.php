<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Command;

use App\Application\Dto\InboxItemResult;
use App\Application\Dto\InboxRequest;
use App\Application\Service\ProjectContextResolver;
use App\Application\UseCase\FormatInboxNotesUseCase;
use App\Presentation\Cli\Output\SymfonyProgressReporter;
use App\Presentation\Cli\PathNormalizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'inbox', description: 'Limpia, estructura y enlaza las notas de Borradores/ e Inbox/')]
final class InboxCommand extends AbstractProjectCommand
{
    public function __construct(
        private readonly FormatInboxNotesUseCase $useCase,
        ProjectContextResolver $contexts,
        PathNormalizer $paths,
    ) {
        parent::__construct($contexts, $paths);
    }

    protected function configure(): void
    {
        $this
            ->addOption('vault', null, InputOption::VALUE_REQUIRED, 'Ruta de la bóveda de Obsidian')
            ->addOption('repo', null, InputOption::VALUE_REQUIRED, 'Repositorio cuya configuración usar (opcional)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Muestra qué se haría sin escribir nada')
            ->setHelp(<<<'HELP'
                Procesa cada nota .md de <comment>Borradores/</comment> e <comment>Inbox/</comment>: la limpia, le añade
                frontmatter YAML, títulos estructurados, [[WikiLinks]] a conceptos (POO, SOLID, Laravel, React,
                PostgreSQL, Arquitectura Limpia...) y diagramas Mermaid si detecta flujos ("A -> B -> C" o listas
                de pasos). El resultado va a <comment>Notas-Procesadas/</comment> y el original se archiva en
                <comment>.git-obsidian/borradores-originales/</comment>.

                  <info>git-obsidian inbox --vault=~/Obsidian/MiBoveda</info>
                  <info>git-obsidian inbox --dry-run</info>
                HELP);
    }

    protected function handle(InputInterface $input, SymfonyStyle $io): int
    {
        $vault = $this->stringOption($input, 'vault');
        $repository = $this->stringOption($input, 'repo');

        $context = $this->contexts->forVault(
            $vault === null ? null : $this->paths->absolute($vault),
            $repository === null ? $this->paths->workingDirectory() : $this->paths->absolute($repository),
        );

        $dryRun = (bool) $input->getOption('dry-run');
        $io->title('git-obsidian · inbox' . ($dryRun ? ' (simulación)' : ''));

        $result = $this->useCase->execute(new InboxRequest($context, $dryRun), new SymfonyProgressReporter($io));

        if ($result->items === []) {
            $io->success(sprintf('No hay notas pendientes en %s.', implode(', ', $result->scannedFolders)));

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($result->items as $item) {
            $rows[] = [
                $item->source,
                $item->target ?? '—',
                $item->concepts === [] ? '—' : implode(', ', $item->concepts),
                $item->diagrams,
                $item->status === InboxItemResult::SKIPPED
                    ? sprintf('%s (%s)', $item->status, $item->reason ?? '')
                    : $item->status,
            ];
        }

        $io->table(['Borrador', 'Nota procesada', 'Conceptos enlazados', 'Diagramas', 'Estado'], $rows);
        $io->success(sprintf(
            '%d de %d notas %s.',
            $dryRun ? count($result->items) : $result->processedCount(),
            count($result->items),
            $dryRun ? 'se procesarían' : 'procesadas',
        ));

        return self::SUCCESS;
    }
}
