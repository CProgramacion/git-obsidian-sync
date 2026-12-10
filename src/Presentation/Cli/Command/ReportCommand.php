<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Command;

use App\Application\Dto\ReportRequest;
use App\Application\Service\ProjectContextResolver;
use App\Application\UseCase\GenerateWeeklyReportUseCase;
use App\Domain\Shared\SpanishCalendar;
use App\Presentation\Cli\PathNormalizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'report', description: 'Genera el reporte semanal en lenguaje no técnico en Bitacoras/')]
final class ReportCommand extends AbstractProjectCommand
{
    public function __construct(
        private readonly GenerateWeeklyReportUseCase $useCase,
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
                'from',
                null,
                InputOption::VALUE_REQUIRED,
                'Fecha inicial AAAA-MM-DD (por defecto, el lunes de esta semana)',
            )
            ->addOption(
                'to',
                null,
                InputOption::VALUE_REQUIRED,
                'Fecha final AAAA-MM-DD (por defecto, el viernes de esta semana)',
            )
            ->addOption('author', null, InputOption::VALUE_REQUIRED, 'Solo commits de este autor (nombre o email)')
            ->setHelp(<<<'HELP'
                Crea o actualiza <comment><Bóveda>/Bitacoras/Reporte-AAAA-MM-DD.md</comment> con un resumen ejecutivo
                agrupado por día y módulo, listo para copiar en bitácoras o reportes de seguimiento.

                  <info>git-obsidian report</info>
                  <info>git-obsidian report --from=2026-12-01 --to=2026-12-05 --author=ana@empresa.com</info>

                Con solo --from (o solo --to) se toma una semana de 7 días a partir de (o hasta) esa fecha.
                HELP);
    }

    protected function handle(InputInterface $input, SymfonyStyle $io): int
    {
        $context = $this->context($input);
        $result = $this->useCase->execute(new ReportRequest(
            $context,
            $this->stringOption($input, 'from'),
            $this->stringOption($input, 'to'),
            $this->stringOption($input, 'author'),
        ));

        $report = $result->report;
        $range = $report->range();

        $io->title(sprintf('git-obsidian · report · %s', $context->config->projectName));
        $io->table(['Periodo', 'Cambios', 'Módulos', 'Autores', 'Nota'], [[
            SpanishCalendar::rangeLabel($range->start(), $range->end()),
            $report->commitCount(),
            count($report->moduleActivity()),
            count($report->authors()),
            $result->notePath . ' (' . $result->outcome->label() . ')',
        ]]);

        $io->section('Texto listo para copiar');
        $io->writeln(OutputFormatter::escape($result->plainText));
        $io->newLine();

        $io->success(sprintf('Nota del reporte %s: %s', $result->outcome->label(), $result->notePath));

        return self::SUCCESS;
    }
}
