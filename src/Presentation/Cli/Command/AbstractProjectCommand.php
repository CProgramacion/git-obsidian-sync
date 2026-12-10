<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Command;

use App\Application\Config\ProjectContext;
use App\Application\Exception\ApplicationException;
use App\Application\Service\ProjectContextResolver;
use App\Domain\Note\WriteOutcome;
use App\Domain\Shared\InvalidValueException;
use App\Presentation\Cli\PathNormalizer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Base de los comandos: opciones --repo/--vault comunes, resolución del contexto del proyecto y
 * traducción de errores esperados a mensajes claros (sin trazas) con código de salida 1.
 */
abstract class AbstractProjectCommand extends Command
{
    public function __construct(
        protected readonly ProjectContextResolver $contexts,
        protected readonly PathNormalizer $paths,
    ) {
        parent::__construct();
    }

    final protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            return $this->handle($input, $io);
        } catch (ApplicationException | InvalidValueException $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    abstract protected function handle(InputInterface $input, SymfonyStyle $io): int;

    protected function addRepositoryOptions(): static
    {
        return $this
            ->addOption(
                'repo',
                null,
                InputOption::VALUE_REQUIRED,
                'Ruta del repositorio Git (por defecto, el directorio actual)',
            )
            ->addOption(
                'vault',
                null,
                InputOption::VALUE_REQUIRED,
                'Ruta de la bóveda de Obsidian (por defecto, la de .git-obsidian.json)',
            );
    }

    protected function context(InputInterface $input): ProjectContext
    {
        $repository = $this->stringOption($input, 'repo');
        $vault = $this->stringOption($input, 'vault');

        return $this->contexts->forRepository(
            $repository === null ? $this->paths->workingDirectory() : $this->paths->absolute($repository),
            $vault === null ? null : $this->paths->absolute($vault),
        );
    }

    protected function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected function outcomeLabel(WriteOutcome $outcome): string
    {
        return match ($outcome) {
            WriteOutcome::Created => '<fg=green>creada</>',
            WriteOutcome::Updated => '<fg=cyan>actualizada</>',
            WriteOutcome::Unchanged => '<fg=gray>sin cambios</>',
            WriteOutcome::Conflict => '<fg=red>conflicto</>',
        };
    }
}
