<?php

declare(strict_types=1);

use App\Application\Port\ClockInterface;
use App\Application\Port\CodeAnalyzerInterface;
use App\Application\Port\CommitQuery;
use App\Application\Port\ConfigRepositoryInterface;
use App\Application\Port\GitRepositoryInterface;
use App\Application\Port\ProgressReporterInterface;
use App\Application\Port\VaultReaderInterface;
use App\Application\Port\VaultWriterInterface;
use App\Domain\Code\FileAnalysis;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtRule;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Diagram\MermaidDiagram;
use App\Domain\Git\CommitHash;
use App\Domain\Module\ModuleName;
use App\Domain\Module\ModulePathRule;
use App\Domain\Note\AutoSection;
use App\Domain\Note\NoteDocument;
use App\Domain\Time\DateRange;
use App\Infrastructure\Analysis\CompositeCodeAnalyzer;
use App\Infrastructure\Clock\SystemClock;
use App\Infrastructure\Config\JsonConfigRepository;
use App\Infrastructure\Git\ProcessGitRepository;
use App\Infrastructure\Vault\FilesystemVaultReader;
use App\Infrastructure\Vault\ObsidianMarkdownVaultWriter;
use App\Presentation\Cli\Output\SymfonyProgressReporter;
use Pest\Preset;
use Symfony\Component\Console\Command\Command;

arch('el dominio no importa nada de infraestructura, presentación, aplicación ni Symfony', function (): void {
    expect('App\Domain')
        ->not->toUse(['App\Infrastructure', 'App\Presentation', 'App\Application', 'Symfony', 'PhpParser']);
});

arch('la aplicación solo depende del dominio (ni infraestructura, ni presentación, ni frameworks)', function (): void {
    expect('App\Application')
        ->not->toUse(['App\Infrastructure', 'App\Presentation', 'Symfony', 'PhpParser']);
});

arch('la infraestructura no depende de la presentación', function (): void {
    expect('App\Infrastructure')->not->toUse('App\Presentation');
});

arch('todo el código fuente declara strict_types', function (): void {
    expect('App')->toUseStrictTypes();
});

arch('los value objects son finales e inmutables', function (): void {
    expect([
        CommitHash::class,
        ModuleName::class,
        DateRange::class,
        MermaidDiagram::class,
        ModulePathRule::class,
        DebtItem::class,
        FileAnalysis::class,
        AutoSection::class,
        NoteDocument::class,
    ])->toBeFinal()->toBeReadonly();
});

arch('la severidad de deuda es un enum inmutable', function (): void {
    expect(DebtSeverity::class)->toBeEnum();
});

arch('los puertos de la aplicación son interfaces', function (): void {
    expect('App\Application\Port')->toBeInterfaces()->ignoring(CommitQuery::class);
});

arch('los casos de uso son clases finales con sufijo UseCase y método execute', function (): void {
    expect('App\Application\UseCase')->toBeFinal()->toHaveSuffix('UseCase')->toHaveMethod('execute');
});

arch('las reglas de deuda implementan la estrategia DebtRule', function (): void {
    expect('App\Domain\Debt\Rule')->toBeFinal()->toImplement(DebtRule::class)->toHaveSuffix('Rule');
});

arch('los comandos de consola extienden Command de Symfony', function (): void {
    expect('App\Presentation\Cli\Command')->toExtend(Command::class)->toHaveSuffix('Command');
});

arch('las excepciones de la aplicación heredan de ApplicationException', function (): void {
    expect('App\Application\Exception')->toExtend(RuntimeException::class)->toHaveSuffix('Exception');
});

arch('no quedan funciones de depuración', function (): void {
    expect(['dd', 'dump', 'var_dump', 'print_r', 'var_export', 'die', 'ray'])->not->toBeUsed();
});

arch('preset de buenas prácticas de PHP', function (): void {
    (new Preset())->php();
});

arch('preset de seguridad', function (): void {
    (new Preset())->security();
});

it('cada adaptador implementa su puerto', function (string $adapter, string $port): void {
    expect(is_subclass_of($adapter, $port))->toBeTrue();
})->with([
    [ProcessGitRepository::class, GitRepositoryInterface::class],
    [CompositeCodeAnalyzer::class, CodeAnalyzerInterface::class],
    [ObsidianMarkdownVaultWriter::class, VaultWriterInterface::class],
    [FilesystemVaultReader::class, VaultReaderInterface::class],
    [JsonConfigRepository::class, ConfigRepositoryInterface::class],
    [SystemClock::class, ClockInterface::class],
    [SymfonyProgressReporter::class, ProgressReporterInterface::class],
]);

it('dominio y aplicación no hacen E/S ni importan frameworks (verificación textual)', function (string $layer): void {
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src/' . $layer)),
        '/\.php$/',
    );

    $violations = [];
    foreach ($files as $file) {
        $code = (string) file_get_contents((string) $file);
        $patterns = [
            '/^use (Symfony|PhpParser|App\\\\Infrastructure|App\\\\Presentation)\\\\/m',
            '/\b(file_get_contents|file_put_contents|fopen|unlink|mkdir|exec|shell_exec|proc_open|passthru)\s*\(/',
        ];

        if ($layer === 'Domain') {
            $patterns[] = '/^use App\\\\Application\\\\/m';
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $code, $match) === 1) {
                $violations[] = basename((string) $file) . ': ' . trim($match[0]);
            }
        }
    }

    expect($violations)->toBe([]);
})->with(['Domain', 'Application']);
