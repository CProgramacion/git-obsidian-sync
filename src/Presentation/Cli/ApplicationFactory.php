<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\Service\ProjectContextResolver;
use App\Application\UseCase\AuditTechnicalDebtUseCase;
use App\Application\UseCase\FormatInboxNotesUseCase;
use App\Application\UseCase\GenerateWeeklyReportUseCase;
use App\Application\UseCase\InitializeProjectUseCase;
use App\Application\UseCase\SyncModuleUseCase;
use App\Infrastructure\Analysis\CompositeCodeAnalyzer;
use App\Infrastructure\Clock\SystemClock;
use App\Infrastructure\Config\JsonConfigRepository;
use App\Infrastructure\Git\ProcessGitRepository;
use App\Infrastructure\Vault\FilesystemVaultReader;
use App\Infrastructure\Vault\ObsidianMarkdownVaultWriter;
use App\Presentation\Cli\Command\AuditCommand;
use App\Presentation\Cli\Command\InboxCommand;
use App\Presentation\Cli\Command\InitCommand;
use App\Presentation\Cli\Command\ReportCommand;
use App\Presentation\Cli\Command\SyncCommand;
use Symfony\Component\Console\Application;

/**
 * Raíz de composición: el único lugar que conoce todas las implementaciones concretas.
 * Se arma a mano (sin contenedor) porque el grafo es pequeño y así queda explícito.
 */
final class ApplicationFactory
{
    public const NAME = 'git-obsidian';
    public const VERSION = '1.0.0';

    public static function create(?PathNormalizer $paths = null): Application
    {
        (new TimezoneDetector())->apply();

        $paths ??= PathNormalizer::fromEnvironment();
        $git = new ProcessGitRepository();
        $analyzer = CompositeCodeAnalyzer::withDefaultAnalyzers();
        $writer = new ObsidianMarkdownVaultWriter();
        $reader = new FilesystemVaultReader();
        $configs = new JsonConfigRepository();
        $clock = new SystemClock();
        $contexts = new ProjectContextResolver($git, $configs);

        $application = new Application(self::NAME, self::VERSION);
        $application->addCommands([
            new InitCommand(new InitializeProjectUseCase($git, $configs, $writer), $contexts, $paths),
            new SyncCommand(new SyncModuleUseCase($git, $analyzer, $writer, $clock), $contexts, $paths),
            new AuditCommand(
                new AuditTechnicalDebtUseCase($git, $analyzer, $writer, $reader, $clock),
                $contexts,
                $paths,
            ),
            new ReportCommand(new GenerateWeeklyReportUseCase($git, $writer, $clock), $contexts, $paths),
            new InboxCommand(new FormatInboxNotesUseCase($reader, $writer, $clock), $contexts, $paths),
        ]);

        return $application;
    }
}
