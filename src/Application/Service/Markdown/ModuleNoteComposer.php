<?php

declare(strict_types=1);

namespace App\Application\Service\Markdown;

use App\Application\Config\ProjectConfig;
use App\Application\Dto\ModuleDocumentation;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\LayerClassifier;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\ResponsibilityInferrer;
use App\Domain\Code\TypeDefinition;
use App\Domain\Concept\Concept;
use App\Domain\Module\ModuleName;
use App\Domain\Note\AutoSection;
use App\Domain\Note\NoteDocument;
use App\Domain\Shared\Text;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Redacta la nota de documentación viva de un módulo.
 */
final readonly class ModuleNoteComposer
{
    public const SECTION_KEY = 'documentacion';
    public const VOLATILE_KEYS = ['last_sync'];

    private const RECENT_COMMITS = 10;
    private const MAX_METHODS = 15;

    public function __construct(
        private ResponsibilityInferrer $responsibilities = new ResponsibilityInferrer(),
        private LayerClassifier $classifier = new LayerClassifier(),
        private FunctionalSummaryComposer $summaries = new FunctionalSummaryComposer(),
    ) {
    }

    /**
     * Claves de frontmatter comunes a cualquier nota de módulo (sync y audit).
     *
     * @return array<string, mixed>
     */
    public static function baseFrontmatter(ProjectConfig $config, ModuleName $module): array
    {
        return [
            'title' => $module->humanized(),
            'project' => $config->projectName,
            'module' => $module->value(),
        ];
    }

    public function compose(ModuleDocumentation $doc, DateTimeImmutable $now): NoteDocument
    {
        $module = $doc->module;
        $files = $this->sortedFiles($doc->files);

        $sections = [
            "## Resumen funcional\n\n"
                . $this->summaries->compose($module, $files, $doc->routes, $doc->readme)
                . "\n\n" . $this->factSheet($doc, $now),
            "## Inventario técnico\n\n" . $this->inventory($files),
            "## Mapa de arquitectura\n\n" . $doc->diagram->toMarkdown(),
            "## Conceptos relacionados\n\n" . $this->concepts($doc->concepts),
            "## Cambios recientes\n\n" . $this->recentChanges($doc),
        ];

        return new NoteDocument(
            $doc->notePath,
            $module->name()->humanized(),
            $this->frontmatter($doc, $files, $now),
            [new AutoSection(self::SECTION_KEY, implode("\n\n", $sections))],
            NoteDocument::DEFAULT_MANUAL_TEMPLATE,
            self::VOLATILE_KEYS,
        );
    }

    /**
     * @param list<FileAnalysis> $files
     * @return array<string, mixed>
     */
    private function frontmatter(ModuleDocumentation $doc, array $files, DateTimeImmutable $now): array
    {
        $module = $doc->module;
        $languages = [];
        foreach ($files as $file) {
            if ($file->language !== Language::Other) {
                $languages[$file->language->value] = true;
            }
        }

        $lastActivity = $module->lastActivity();

        return self::baseFrontmatter($doc->config, $module->name()) + [
            'status' => $module->status($now)->value,
            'last_sync' => $now->format(DateTimeInterface::ATOM),
            'commits_count' => $module->commitCount(),
            'files_count' => count($files),
            'branch' => $doc->revision,
            'last_commit' => $lastActivity?->format('Y-m-d'),
            'tags' => [
                'modulo',
                'proyecto/' . $doc->config->projectSlug(),
                ...array_map('strval', array_keys($languages)),
            ],
        ];
    }

    private function factSheet(ModuleDocumentation $doc, DateTimeImmutable $now): string
    {
        $module = $doc->module;
        $first = $module->firstActivity();
        $last = $module->lastActivity();
        $roots = $module->roots();

        $lines = [
            sprintf('**Estado:** %s', $module->status($now)->label()),
            sprintf(
                '**Commits:** %d · **Primer cambio:** %s · **Último cambio:** %s',
                $module->commitCount(),
                $first?->format('Y-m-d') ?? '—',
                $last?->format('Y-m-d') ?? '—',
            ),
            sprintf(
                '**Rama analizada:** %s · **Archivos documentados:** %d',
                Markdown::code($doc->revision),
                count($doc->files),
            ),
        ];

        if ($roots !== []) {
            $lines[] = '**Carpetas raíz:** ' . implode(', ', array_map(Markdown::code(...), $roots));
        }

        return Markdown::callout(
            'info',
            'Ficha del módulo',
            array_map(static fn (string $l): string => '- ' . $l, $lines),
        );
    }

    /**
     * @param list<FileAnalysis> $files
     */
    private function inventory(array $files): string
    {
        if ($files === []) {
            return '_No se encontraron archivos de código analizables para este módulo._';
        }

        $rows = [];
        $details = [];
        foreach ($files as $file) {
            $layer = $this->classifier->classifyFile($file);
            $rows[] = [
                Markdown::code($file->path),
                $layer->label(),
                $file->language->label(),
                $this->contentSummary($file),
            ];
            $details[] = $this->fileDetail($file);
        }

        return Markdown::table(
            ['Archivo', 'Capa', 'Lenguaje', 'Contenido'],
            $rows,
        ) . "\n\n" . implode("\n\n", $details);
    }

    private function fileDetail(FileAnalysis $file): string
    {
        $lines = ['### ' . Markdown::code($file->path), ''];

        if ($file->parseError !== null) {
            $lines[] = '> [!warning] No se pudo analizar por completo: ' . Markdown::inline($file->parseError);
            $lines[] = '';
        }

        if ($file->namespace !== null) {
            $lines[] = '- **Namespace:** ' . Markdown::code($file->namespace);
        }

        foreach ($file->types as $type) {
            $lines = [...$lines, ...$this->typeDetail($type, $file)];
        }

        foreach ($file->functions as $function) {
            $kind = match (true) {
                $function->component => 'Componente',
                $function->hook => 'Hook',
                default => 'Función',
            };
            $lines[] = sprintf(
                '- **%s** %s — %s',
                $kind,
                Markdown::code($function->signature()),
                $this->responsibilities->forFunction($function, $file),
            );
        }

        if ($file->routes !== []) {
            $lines[] = '- **Rutas:**';
            foreach ($file->routes as $route) {
                $target = $route->controllerShortName() === null
                    ? ''
                    : ' → ' . Markdown::code(
                        $route->controllerShortName() . ($route->action === null ? '' : '@' . $route->action),
                    );
                $lines[] = '  - ' . Markdown::code($route->label()) . $target;
            }
        }

        if ($file->apiCalls !== []) {
            $calls = array_values(
                array_unique(array_map(static fn ($call): string => $call->label(), $file->apiCalls)),
            );
            $lines[] = '- **Llamadas HTTP:** ' . implode(', ', array_map(Markdown::code(...), $calls));
        }

        if ($file->tablesDefined !== []) {
            $lines[] = '- **Tablas definidas:** ' . implode(', ', array_map(Markdown::code(...), $file->tablesDefined));
        }

        if ($file->types === [] && $file->functions === []) {
            $lines[] = '- ' . $this->responsibilities->forFile($file);
        }

        return rtrim(implode("\n", $lines));
    }

    /**
     * @return list<string>
     */
    private function typeDetail(TypeDefinition $type, FileAnalysis $file): array
    {
        $lines = [sprintf(
            '- **%s** %s — %s',
            $type->kind->label(),
            Markdown::code($type->name),
            $this->responsibilities->forType($type, $file->path),
        )];

        $relations = [];
        if ($type->extends !== null) {
            $relations[] = 'hereda de ' . Markdown::code($this->shortName($type->extends));
        }
        if ($type->implements !== []) {
            $relations[] = 'implementa ' . implode(
                ', ',
                array_map(fn (string $i): string => Markdown::code($this->shortName($i)), $type->implements),
            );
        }
        if ($relations !== []) {
            $lines[] = '  - ' . Text::ucfirst(implode(' · ', $relations));
        }

        if ($type->dependencies !== []) {
            $lines[] = '  - Dependencias inyectadas: '
                . implode(
                    ', ',
                    array_map(fn (string $d): string => Markdown::code($this->shortName($d)), $type->dependencies),
                );
        }

        if ($type->tableName !== null) {
            $lines[] = '  - Tabla: ' . Markdown::code($type->tableName);
        }

        $methods = $type->publicMethods();
        if ($methods !== []) {
            $lines[] = '  - Métodos públicos:';
            foreach (array_slice($methods, 0, self::MAX_METHODS) as $method) {
                $lines[] = '    - ' . $this->methodLine($method);
            }

            if (count($methods) > self::MAX_METHODS) {
                $lines[] = sprintf('    - … y %d más', count($methods) - self::MAX_METHODS);
            }
        }

        return $lines;
    }

    private function methodLine(MethodInfo $method): string
    {
        $line = Markdown::code(($method->isStatic ? 'static ' : '') . $method->signature());
        if ($method->summary !== null) {
            $line .= ' — ' . Markdown::sentence(Markdown::inline($method->summary));
        }

        return $line;
    }

    private function contentSummary(FileAnalysis $file): string
    {
        $parts = [];
        $count = static fn (int $n, string $one, string $many): string => sprintf('%d %s', $n, $n === 1 ? $one : $many);

        if ($file->types !== []) {
            $parts[] = $count(count($file->types), 'tipo', 'tipos');
            $methods = array_sum(
                array_map(static fn (TypeDefinition $t): int => count($t->publicMethods()), $file->types),
            );
            if ($methods > 0) {
                $parts[] = $count($methods, 'método público', 'métodos públicos');
            }
        }

        $components = count($file->components());
        if ($components > 0) {
            $parts[] = $count($components, 'componente', 'componentes');
        }

        $functions = count($file->functions) - $components;
        if ($functions > 0) {
            $parts[] = $count($functions, 'función', 'funciones');
        }

        if ($file->routes !== []) {
            $parts[] = $count(count($file->routes), 'ruta', 'rutas');
        }

        $tables = $file->tables();
        if ($tables !== []) {
            $parts[] = $count(count($tables), 'tabla', 'tablas');
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }

    /**
     * @param list<Concept> $concepts
     */
    private function concepts(array $concepts): string
    {
        if ($concepts === []) {
            return '_No se detectaron conceptos técnicos destacables._';
        }

        return implode(' · ', array_map(static fn (Concept $c): string => $c->link(), $concepts));
    }

    private function recentChanges(ModuleDocumentation $doc): string
    {
        $commits = array_slice($doc->module->commits(), 0, self::RECENT_COMMITS);
        if ($commits === []) {
            return '_Sin commits en el periodo analizado._';
        }

        $rows = [];
        foreach ($commits as $commit) {
            $rows[] = [
                $commit->authoredAt()->format('Y-m-d'),
                Markdown::code($commit->hash()->short()),
                $commit->category()->label(),
                Markdown::inline($commit->conventional()->description),
                Markdown::inline($commit->authorName()),
            ];
        }

        $table = Markdown::table(['Fecha', 'Commit', 'Tipo', 'Descripción', 'Autor'], $rows);
        $hidden = $doc->module->commitCount() - count($commits);

        return $hidden > 0 ? $table . sprintf("\n\n_… y %d commits anteriores._", $hidden) : $table;
    }

    /**
     * @param list<FileAnalysis> $files
     * @return list<FileAnalysis>
     */
    private function sortedFiles(array $files): array
    {
        usort($files, fn (FileAnalysis $a, FileAnalysis $b): int => [
            $this->classifier->classifyFile($a)->order(),
            $a->path,
        ] <=> [
            $this->classifier->classifyFile($b)->order(),
            $b->path,
        ]);

        return $files;
    }

    private function shortName(string $fullName): string
    {
        $parts = explode('\\', $fullName);

        return (string) end($parts);
    }
}
