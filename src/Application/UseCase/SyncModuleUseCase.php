<?php

declare(strict_types=1);

namespace App\Application\UseCase;

use App\Application\Dto\ModuleDocumentation;
use App\Application\Dto\ModuleSyncResult;
use App\Application\Dto\SyncRequest;
use App\Application\Dto\SyncResult;
use App\Application\Exception\GitOperationException;
use App\Application\Exception\ModuleNotFoundException;
use App\Application\Port\ClockInterface;
use App\Application\Port\CodeAnalyzerInterface;
use App\Application\Port\CommitQuery;
use App\Application\Port\GitRepositoryInterface;
use App\Application\Port\ProgressReporterInterface;
use App\Application\Port\VaultWriterInterface;
use App\Application\Progress\NullProgressReporter;
use App\Application\Service\Markdown\ModuleNoteComposer;
use App\Application\Service\Markdown\ProjectIndexComposer;
use App\Application\Service\VaultLayout;
use App\Domain\Code\FileAnalysis;
use App\Domain\Concept\CodeConceptDetector;
use App\Domain\Diagram\ArchitectureMapBuilder;
use App\Domain\Module\Module;
use App\Domain\Module\ModuleGrouping;
use App\Domain\Module\ModuleResolver;
use App\Domain\Shared\Text;

/**
 * Documenta cada módulo en <Bóveda>/Proyectos/<Proyecto>/<Módulo>.md: resumen funcional,
 * inventario técnico, mapa de arquitectura Mermaid, conceptos relacionados y cambios recientes.
 */
final readonly class SyncModuleUseCase
{
    public const MAX_FILE_BYTES = 524288;

    public function __construct(
        private GitRepositoryInterface $git,
        private CodeAnalyzerInterface $analyzer,
        private VaultWriterInterface $vault,
        private ClockInterface $clock,
        private ArchitectureMapBuilder $mapBuilder = new ArchitectureMapBuilder(),
        private CodeConceptDetector $conceptDetector = new CodeConceptDetector(),
        private ModuleNoteComposer $noteComposer = new ModuleNoteComposer(),
        private ProjectIndexComposer $indexComposer = new ProjectIndexComposer(),
    ) {
    }

    public function execute(
        SyncRequest $request,
        ProgressReporterInterface $progress = new NullProgressReporter(),
    ): SyncResult {
        $context = $request->context;
        $repository = $context->repositoryPath;
        $config = $context->config;
        $now = $this->clock->now();

        $revision = $this->resolveRevision($repository, $request->branch);
        $label = $revision ?? 'sin commits';

        $commits = $revision === null
            ? []
            : $this->git->log($repository, new CommitQuery(since: $request->since, revision: $revision));

        $resolver = new ModuleResolver($config->groupingPolicy());
        $grouping = $resolver->group($commits);
        $modules = $this->selectModules($grouping, $request->module);

        $files = $revision === null ? [] : array_values(array_filter(
            $this->git->listFiles($repository, $revision),
            static fn (string $path): bool => !$resolver->policy()->ignored->isIgnored($path),
        ));
        $routeFiles = $this->analyzeAll($repository, $revision, $this->routeFiles($files));
        $layout = new VaultLayout($config);

        $results = [];
        $progress->start(count($modules), 'Sincronizando módulos');

        foreach ($modules as $module) {
            $analyses = $this->analyzeAll($repository, $revision, $this->inventory($module, $files));
            $diagram = $this->mapBuilder->build($analyses, $routeFiles);
            $concepts = $this->conceptDetector->detect($analyses);
            $notePath = $layout->moduleNote($module->name());

            $note = $this->noteComposer->compose(new ModuleDocumentation(
                $config,
                $module,
                $notePath,
                $label,
                $analyses,
                $this->mapBuilder->routesForModule($analyses, $routeFiles),
                $diagram,
                $concepts,
                $this->readme($repository, $revision, $module),
            ), $now);

            $results[] = new ModuleSyncResult(
                $module->name()->value(),
                $notePath,
                $this->vault->writeNote($context->vaultPath, $note),
                $module->commitCount(),
                count($analyses),
                $diagram->nodeCount(),
                $diagram->edgeCount(),
                array_map(static fn ($concept): string => $concept->name, $concepts),
            );

            $progress->advance($module->name()->value());
        }

        $progress->finish();

        $index = $this->indexComposer->compose($config, $grouping, $now, $label);
        $indexOutcome = $this->vault->writeNote($context->vaultPath, $index);

        return new SyncResult(
            $label,
            count($commits),
            $results,
            count($grouping->unassigned()),
            $index->path,
            $indexOutcome,
        );
    }

    private function resolveRevision(string $repository, ?string $branch): ?string
    {
        if ($branch !== null && trim($branch) !== '') {
            if (!$this->git->revisionExists($repository, trim($branch))) {
                throw GitOperationException::unknownRevision(trim($branch));
            }

            return trim($branch);
        }

        if (!$this->git->hasCommits($repository)) {
            return null;
        }

        return $this->git->currentBranch($repository) ?? 'HEAD';
    }

    /**
     * @return list<Module>
     */
    private function selectModules(ModuleGrouping $grouping, ?string $name): array
    {
        if ($name === null || trim($name) === '') {
            return $grouping->modules();
        }

        $module = $grouping->find($name);
        if ($module === null) {
            throw ModuleNotFoundException::named($name, $grouping->names());
        }

        return [$module];
    }

    /**
     * Archivos del módulo: todo lo que cuelga de sus carpetas raíz más los archivos que
     * tocaron sus commits y siguen existiendo en la revisión analizada.
     *
     * @param list<string> $files
     * @return list<string>
     */
    private function inventory(Module $module, array $files): array
    {
        $existing = array_fill_keys($files, true);
        $paths = [];

        foreach ($files as $file) {
            foreach ($module->roots() as $root) {
                if (str_starts_with($file, $root . '/')) {
                    $paths[$file] = true;
                }
            }
        }

        foreach ($module->paths() as $path) {
            if (isset($existing[$path])) {
                $paths[$path] = true;
            }
        }

        $inventory = array_values(array_filter(
            array_map('strval', array_keys($paths)),
            fn (string $path): bool => $this->analyzer->supports($path),
        ));
        sort($inventory);

        return $inventory;
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function routeFiles(array $files): array
    {
        return array_values(array_filter(
            $files,
            static fn (string $path): bool => str_starts_with($path, 'routes/') && str_ends_with($path, '.php'),
        ));
    }

    /**
     * @param list<string> $paths
     * @return list<FileAnalysis>
     */
    private function analyzeAll(string $repository, ?string $revision, array $paths): array
    {
        if ($revision === null) {
            return [];
        }

        $analyses = [];
        foreach ($paths as $path) {
            $contents = $this->git->readFile($repository, $path, $revision);
            if ($contents === null || strlen($contents) > self::MAX_FILE_BYTES) {
                continue;
            }

            $analyses[] = $this->analyzer->analyze($path, $contents);
        }

        return $analyses;
    }

    /**
     * Primer párrafo del README.md de la carpeta raíz del módulo, si existe.
     */
    private function readme(string $repository, ?string $revision, Module $module): ?string
    {
        if ($revision === null) {
            return null;
        }

        foreach ($module->roots() as $root) {
            $contents = $this->git->readFile($repository, $root . '/README.md', $revision);
            if ($contents === null) {
                continue;
            }

            $paragraph = [];
            foreach (explode("\n", str_replace("\r\n", "\n", $contents)) as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                    if ($paragraph !== []) {
                        break;
                    }
                    continue;
                }
                $paragraph[] = $trimmed;
            }

            if ($paragraph !== []) {
                return Text::truncate(implode(' ', $paragraph), 400);
            }
        }

        return null;
    }
}
