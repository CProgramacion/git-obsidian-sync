<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Output;

use App\Application\Port\ProgressReporterInterface;
use App\Domain\Shared\Text;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Adaptador del puerto de progreso a una barra de progreso de Symfony Console.
 */
final class SymfonyProgressReporter implements ProgressReporterInterface
{
    private ?ProgressBar $bar = null;

    public function __construct(private readonly SymfonyStyle $io)
    {
    }

    public function start(int $total, string $message): void
    {
        $this->bar = null;
        if ($this->io->isQuiet() || $total < 1) {
            return;
        }

        $this->bar = $this->io->createProgressBar($total);
        $this->bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% · %message%');
        $this->bar->setMessage($message);
        $this->bar->start();
    }

    public function advance(string $detail = ''): void
    {
        if ($this->bar === null) {
            return;
        }

        if ($detail !== '') {
            $this->bar->setMessage(Text::truncate($detail, 60));
        }

        $this->bar->advance();
    }

    public function finish(): void
    {
        if ($this->bar === null) {
            return;
        }

        $this->bar->setMessage('listo');
        $this->bar->finish();
        $this->io->newLine(2);
        $this->bar = null;
    }
}
