<?php

declare(strict_types=1);

namespace App\Application\UseCase;

use App\Application\Config\ProjectConfig;
use App\Application\Dto\AuditRequest;
use App\Application\Dto\AuditResult;
use App\Application\Dto\NoteWriteResult;
use App\Application\Exception\ModuleNotFoundException;
use App\Application\Port\ClockInterface;
use App\Application\Port\CodeAnalyzerInterface;
use App\Application\Port\CommitQuery;
use App\Application\Port\GitRepositoryInterface;
use App\Application\Port\ProgressReporterInterface;
use App\Application\Port\VaultReaderInterface;
use App\Application\Port\VaultWriterInterface;
use App\Application\Progress\NullProgressReporter;
use App\Application\Service\Markdown\DebtRadarComposer;
use App\Application\Service\Markdown\ModuleNoteComposer;
use App\Application\Service\Markdown\ProjectIndexComposer;
use App\Application\Service\VaultLayout;
use App\Domain\Code\FileAnalysis;
use App\Domain\Debt\AuditContext;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtReport;
use App\Domain\Debt\TechnicalDebtAuditor;
use App\Domain\Debt\TestIndex;
use App\Domain\Module\ModuleGrouping;
use App\Domain\Module\ModuleName;
use App\Domain\Module\ModuleResolver;
use App\Domain\Note\AutoSection;
use App\Domain\Note\ChecklistState;
use App\Domain\Note\NoteDocument;
use App\Domain\Shared\Text;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Audita la deuda técnica de los archivos nuevos o modificados y publica un checklist
 * ordenado por severidad en la sección "## Radar de Deuda Técnica" de cada módulo.
 */
final readonly class AuditTechnicalDebtUseCase
{
    public const DEFAULT_SINCE = '30 days ago';
    public const VOLATILE_KEYS = ['last_audit'];

    private TechnicalDebtAuditor $auditor;

    public function __construct(
        private GitRepositoryInterface $git,
        private CodeAnalyzerInterface $analyzer,
        private VaultWriterInterface $writer,
        private VaultReaderInterface $reader,
        private ClockInterface $clock,
        ?TechnicalDebtAuditor $auditor = null,
        private DebtRadarComposer $radar = new DebtRadarComposer(),
        private ProjectIndexComposer $indexComposer = new ProjectIndexComposer(),
    ) {
        $this->auditor = $auditor ?? TechnicalDebtAuditor::withDefaultRules();
    }

    public function execute(
        AuditRequest $request,
        ProgressReporterInterface $progress = new NullProgressReporter(),
    ): AuditResult {
        $context = $request->context;
        $repository = $context->repositoryPath;
        $config = $context->config;
        $now = $this->clock->now();

        $resolver = new ModuleResolver($config->groupingPolicy());
        $hasCommits = $this->git->hasCommits($repository);
        $grouping = $resolver->group($hasCommits ? $this->git->log($repository, new CommitQuery()) : []);

        $workingFiles = array_values(array_filter(
            $this->git->listFiles($repository),
            static fn (string $path): bool => !$resolver->policy()->ignored->isIgnored($path),
        ));
        $workingSet = array_fill_keys($workingFiles, true);

        [$candidates, $scope] = $this->scope($request, $repository, $hasCommits, $workingFiles);
        $candidates = array_values(array_filter(
            $candidates,
            fn (string $path): bool => isset($workingSet[$path]) && $this->analyzer->supports($path),
        ));

        $moduleOf = [];
        foreach ($candidates as $path) {
            $moduleOf[$path] = $resolver->resolveName($path, $grouping)?->value();
        }

        if ($request->module !== null && trim($request->module) !== '') {
            [$candidates, $moduleOf] = $this->restrictToModule($request->module, $candidates, $moduleOf, $grouping);
            $scope .= sprintf(' del módulo %s', $request->module);
        }

        $analyses = $this->analyze($repository, $candidates, $progress);
        $tests = $this->testIndex($repository, $workingFiles, $config);
        $report = $this->auditor->audit($analyses, new AuditContext($config->auditThresholds(), $tests));

        [$perModule, $unassigned] = $this->splitByModule($report, $moduleOf);
        $notes = $this->writeRadars($context->vaultPath, $config, $perModule, $unassigned, $scope, $now);

        return new AuditResult($report, $perModule, $unassigned, $notes, count($analyses), $scope);
    }

    /**
     * @param list<string> $workingFiles
     * @return array{0: list<string>, 1: string}
     */
    private function scope(AuditRequest $request, string $repository, bool $hasCommits, array $workingFiles): array
    {
        if ($request->allFiles) {
            return [$workingFiles, 'todos los archivos del repositorio'];
        }

        $since = $request->since !== null && trim($request->since) !== '' ? trim($request->since) : self::DEFAULT_SINCE;
        $paths = [];

        if ($hasCommits) {
            foreach ($this->git->log($repository, new CommitQuery(since: $since)) as $commit) {
                foreach ($commit->changes() as $change) {
                    if (!$change->isDeletion()) {
                        $paths[$change->path] = true;
                    }
                }
            }
        }

        foreach ($this->git->workingTreeChanges($repository) as $path) {
            $paths[$path] = true;
        }

        $candidates = array_map('strval', array_keys($paths));
        sort($candidates);

        return [$candidates, sprintf('archivos nuevos o modificados desde «%s» y cambios sin confirmar', $since)];
    }

    /**
     * @param list<string> $candidates
     * @param array<string, ?string> $moduleOf
     * @return array{0: list<string>, 1: array<string, ?string>}
     */
    private function restrictToModule(
        string $module,
        array $candidates,
        array $moduleOf,
        ModuleGrouping $grouping,
    ): array {
        $key = Text::key($module);
        $known = $grouping->find($module) !== null;
        $filtered = array_values(array_filter(
            $candidates,
            static fn (string $path): bool => ($moduleOf[$path] ?? null) !== null
                && Text::key((string) $moduleOf[$path]) === $key,
        ));

        if (!$known && $filtered === []) {
            throw ModuleNotFoundException::named($module, $grouping->names());
        }

        return [$filtered, array_intersect_key($moduleOf, array_fill_keys($filtered, true))];
    }

    /**
     * @param list<string> $paths
     * @return list<FileAnalysis>
     */
    private function analyze(string $repository, array $paths, ProgressReporterInterface $progress): array
    {
        $analyses = [];
        $progress->start(count($paths), 'Auditando archivos');

        foreach ($paths as $path) {
            $contents = $this->git->readFile($repository, $path);
            if ($contents !== null && strlen($contents) <= SyncModuleUseCase::MAX_FILE_BYTES) {
                $analyses[] = $this->analyzer->analyze($path, $contents);
            }
            $progress->advance($path);
        }

        $progress->finish();

        return $analyses;
    }

    /**
     * @param list<string> $workingFiles
     */
    private function testIndex(string $repository, array $workingFiles, ProjectConfig $config): TestIndex
    {
        $contents = [];

        foreach ($workingFiles as $path) {
            if (!TestIndex::isTestPath($path, $config->testDirectories) || !$this->analyzer->supports($path)) {
                continue;
            }

            $source = $this->git->readFile($repository, $path);
            if ($source !== null && strlen($source) <= SyncModuleUseCase::MAX_FILE_BYTES) {
                $contents[$path] = $source;
            }
        }

        return TestIndex::fromFiles($contents);
    }

    /**
     * @param array<string, ?string> $moduleOf
     * @return array{0: array<string, DebtReport>, 1: DebtReport}
     */
    private function splitByModule(DebtReport $report, array $moduleOf): array
    {
        $byModule = [];
        foreach (array_unique(array_filter($moduleOf, static fn (?string $m): bool => $m !== null)) as $module) {
            $byModule[(string) $module] = [];
        }

        $unassigned = [];
        foreach ($report->items() as $item) {
            $module = $moduleOf[$item->path] ?? null;
            if ($module === null) {
                $unassigned[] = $item;
                continue;
            }

            $byModule[$module][] = $item;
        }

        ksort($byModule);

        return [
            array_map(static fn (array $items): DebtReport => DebtReport::fromItems($items), $byModule),
            DebtReport::fromItems($unassigned),
        ];
    }

    /**
     * @param array<string, DebtReport> $perModule
     * @return list<NoteWriteResult>
     */
    private function writeRadars(
        string $vault,
        ProjectConfig $config,
        array $perModule,
        DebtReport $unassigned,
        string $scope,
        DateTimeImmutable $now,
    ): array {
        $layout = new VaultLayout($config);
        $notes = [];

        foreach ($perModule as $module => $moduleReport) {
            $name = ModuleName::fromString($module);
            $path = $layout->moduleNote($name);

            $note = new NoteDocument(
                $path,
                $name->humanized(),
                ModuleNoteComposer::baseFrontmatter($config, $name) + [
                    'debt_open' => $this->openItems($moduleReport, $this->checkedIds($vault, $path)),
                    'last_audit' => $now->format(DateTimeInterface::ATOM),
                    'tags' => ['modulo', 'proyecto/' . $config->projectSlug()],
                ],
                [new AutoSection(
                    DebtRadarComposer::SECTION_KEY,
                    $this->radar->compose($moduleReport, $scope, $this->checkedIds($vault, $path)),
                )],
                NoteDocument::DEFAULT_MANUAL_TEMPLATE,
                self::VOLATILE_KEYS,
            );

            $notes[] = new NoteWriteResult($path, $this->writer->writeNote($vault, $note), $module);
        }

        $indexPath = $layout->indexNote();
        $index = $this->indexComposer
            ->radar($config, $perModule, $unassigned, $scope, $this->checkedIds($vault, $indexPath), $now);
        $notes[] = new NoteWriteResult($indexPath, $this->writer->writeNote($vault, $index), 'Índice del proyecto');

        return $notes;
    }

    /**
     * @return list<string>
     */
    private function checkedIds(string $vault, string $path): array
    {
        $note = $this->reader->readNote($vault, $path);

        return $note === null ? [] : ChecklistState::checkedBlockIds($note->body);
    }

    /**
     * @param list<string> $checkedIds
     */
    private function openItems(DebtReport $report, array $checkedIds): int
    {
        $checked = array_fill_keys($checkedIds, true);

        return count(
            array_filter($report->items(), static fn (DebtItem $item): bool => !isset($checked[$item->blockId()])),
        );
    }
}
