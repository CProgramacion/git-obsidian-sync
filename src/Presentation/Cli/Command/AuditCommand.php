<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Command;

use App\Application\Dto\AuditRequest;
use App\Application\Service\ProjectContextResolver;
use App\Application\UseCase\AuditTechnicalDebtUseCase;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Note\WriteOutcome;
use App\Presentation\Cli\Output\SymfonyProgressReporter;
use App\Presentation\Cli\PathNormalizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'audit', description: 'Audita la deuda técnica y publica un checklist por severidad en Obsidian')]
final class AuditCommand extends AbstractProjectCommand
{
    private const COLORS = [
        'critica' => 'red',
        'alta' => 'bright-red',
        'media' => 'yellow',
        'baja' => 'cyan',
    ];

    public function __construct(
        private readonly AuditTechnicalDebtUseCase $useCase,
        ProjectContextResolver $contexts,
        PathNormalizer $paths,
    ) {
        parent::__construct($contexts, $paths);
    }

    protected function configure(): void
    {
        $this
            ->addRepositoryOptions()
            ->addOption('module', null, InputOption::VALUE_REQUIRED, 'Audita solo los archivos de este módulo')
            ->addOption(
                'since',
                null,
                InputOption::VALUE_REQUIRED,
                'Archivos modificados desde esta fecha',
                AuditTechnicalDebtUseCase::DEFAULT_SINCE,
            )
            ->addOption(
                'all',
                null,
                InputOption::VALUE_NONE,
                'Audita todos los archivos, no solo los nuevos o modificados',
            )
            ->addOption(
                'fail-on',
                null,
                InputOption::VALUE_REQUIRED,
                'Termina con código 1 si hay hallazgos de esta severidad o mayor (critica, alta, media, baja)',
            )
            ->setHelp(<<<'HELP'
                Revisa los archivos nuevos o modificados (commits recientes y cambios sin confirmar) y detecta:

                  - clases y casos de uso sin test correspondiente en tests/;
                  - métodos de más de 35 líneas o con complejidad ciclomática alta;
                  - comentarios TODO, FIXME, HACK y anotaciones @deprecated;
                  - violaciones de capas (DB:: o SQL directo en controladores, dominio acoplado a frameworks).

                El checklist se escribe en la sección <comment>## Radar de Deuda Técnica</comment> de cada módulo
                y conserva las casillas que marques en Obsidian.

                  <info>git-obsidian audit</info>
                  <info>git-obsidian audit --module=Respel --all --fail-on=critica</info>
                HELP);
    }

    protected function handle(InputInterface $input, SymfonyStyle $io): int
    {
        $failOn = $this->stringOption($input, 'fail-on');
        $threshold = $failOn === null ? null : DebtSeverity::fromString($failOn);

        $context = $this->context($input);
        $io->title(sprintf('git-obsidian · audit · %s', $context->config->projectName));

        $result = $this->useCase->execute(new AuditRequest(
            $context,
            $this->stringOption($input, 'module'),
            $this->stringOption($input, 'since'),
            (bool) $input->getOption('all'),
        ), new SymfonyProgressReporter($io));

        $io->text(sprintf('Alcance: %s · %d archivos auditados.', $result->scope, $result->filesAudited));
        $io->newLine();

        $counts = $result->report->countBySeverity();
        $io->table(
            array_map(fn (DebtSeverity $s): string => $this->badge($s), DebtSeverity::ordered()),
            [array_map(static fn (DebtSeverity $s): int => $counts[$s->value] ?? 0, DebtSeverity::ordered())],
        );

        if ($result->report->isEmpty()) {
            $io->success('Sin deuda técnica detectada en el alcance auditado.');
        } else {
            $io->section(sprintf('Radar de Deuda Técnica (%d hallazgos)', $result->report->count()));
            foreach ($result->report->items() as $item) {
                $io->writeln($this->checklistLine($item));
            }
            $io->newLine();
        }

        $rows = [];
        foreach ($result->notes as $note) {
            $rows[] = [$note->label, $this->outcomeLabel($note->outcome), $note->path];
            if ($note->outcome === WriteOutcome::Conflict) {
                $io->warning(sprintf('%s no se actualizó: revisa sus marcadores AUTO-GENERATED.', $note->path));
            }
        }
        $io->table(['Nota', 'Estado', 'Ruta en la bóveda'], $rows);

        if ($threshold !== null && $result->report->hasAtLeast($threshold)) {
            $io->error(sprintf('Hay hallazgos de severidad %s o superior.', mb_strtolower($threshold->label())));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function checklistLine(DebtItem $item): string
    {
        return sprintf(
            '- [ ] %s %s: %s <fg=gray>(%s)</>',
            $this->badge($item->severity),
            OutputFormatter::escape($item->category->label()),
            OutputFormatter::escape($item->message),
            OutputFormatter::escape($item->location()),
        );
    }

    private function badge(DebtSeverity $severity): string
    {
        return sprintf('<fg=%s;options=bold>%s</>', self::COLORS[$severity->value], mb_strtoupper($severity->label()));
    }
}
