<?php

declare(strict_types=1);

namespace App\Application\Service\Markdown;

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Layer;
use App\Domain\Code\LayerClassifier;
use App\Domain\Code\RouteDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Git\ChangeCategory;
use App\Domain\Module\Module;
use App\Domain\Shared\Text;

/**
 * Redacta en español claro qué hace un módulo y qué problema resuelve, a partir de su README,
 * los docblocks, los casos de uso, los endpoints, las tablas y el historial de commits.
 */
final readonly class FunctionalSummaryComposer
{
    private const MAX_ITEMS = 4;

    public function __construct(private LayerClassifier $classifier = new LayerClassifier())
    {
    }

    /**
     * @param list<FileAnalysis> $files
     * @param list<RouteDefinition> $routes rutas que apuntan a controladores del módulo
     */
    public function compose(Module $module, array $files, array $routes, ?string $readme = null): string
    {
        $name = $module->name()->humanized();
        $useCases = $this->typesInLayer($files, Layer::UseCase);
        $controllers = $this->typesInLayer($files, Layer::Controller);
        $components = [];
        foreach ($files as $file) {
            foreach ($file->components() as $component) {
                $components[] = $component->name;
            }
        }

        $tables = [];
        foreach ($files as $file) {
            $tables = [...$tables, ...$file->tables()];
        }
        $tables = array_values(array_unique($tables));
        sort($tables);

        $paragraphs = [
            sprintf('El módulo **%s** %s', $name, $this->purpose($files, $readme, $useCases)),
            '**¿Qué hace?** ' . $this->capabilities($routes, $controllers, $useCases, $components, $tables, $files),
            '**¿Qué problema resuelve?** ' . $this->problem($module, $useCases),
        ];

        return implode("\n\n", $paragraphs);
    }

    /**
     * @param list<FileAnalysis> $files
     * @param list<string> $useCases
     */
    private function purpose(array $files, ?string $readme, array $useCases): string
    {
        if ($readme !== null && trim($readme) !== '') {
            return 'se describe así en su documentación: ' . Markdown::sentence(Markdown::inline(trim($readme)));
        }

        foreach ([Layer::UseCase, Layer::Controller, Layer::Domain] as $layer) {
            foreach ($files as $file) {
                foreach ($file->types as $type) {
                    if ($type->summary !== null && $this->classifier->classifyType($type, $file->path) === $layer) {
                        $summary = Text::lcfirst(Markdown::inline($type->summary));

                        return 'se encarga de lo siguiente: ' . Markdown::sentence($summary);
                    }
                }
            }
        }

        if ($useCases !== []) {
            return sprintf(
                'reúne la lógica de negocio para %s.',
                Text::joinList(
                    array_map(
                        fn (string $useCase): string => $this->operation($useCase),
                        array_slice($useCases, 0, self::MAX_ITEMS),
                    ),
                ),
            );
        }

        return sprintf(
            'agrupa el código relacionado con «%s» repartido en %d %s.',
            Text::lcfirst(Text::humanize($this->stemOfFirst($files))),
            count($files),
            Text::pluralize(count($files), 'archivo', 'archivos'),
        );
    }

    /**
     * @param list<RouteDefinition> $routes
     * @param list<string> $controllers
     * @param list<string> $useCases
     * @param list<string> $components
     * @param list<string> $tables
     * @param list<FileAnalysis> $files
     */
    private function capabilities(
        array $routes,
        array $controllers,
        array $useCases,
        array $components,
        array $tables,
        array $files,
    ): string {
        $parts = [];

        if ($routes !== []) {
            $labels = array_values(
                array_unique(array_map(static fn (RouteDefinition $r): string => $r->label(), $routes)),
            );
            $parts[] = sprintf(
                'expone %d %s (%s)',
                count($labels),
                Text::pluralize(count($labels), 'endpoint', 'endpoints'),
                $this->codeList($labels),
            );
        } elseif ($controllers !== []) {
            $parts[] = sprintf('recibe peticiones a través de %s', $this->codeList($controllers));
        }

        if ($components !== []) {
            $parts[] = sprintf(
                'muestra %d %s de interfaz (%s)',
                count($components),
                Text::pluralize(count($components), 'componente', 'componentes'),
                $this->codeList($components),
            );
        }

        if ($useCases !== []) {
            $parts[] = sprintf(
                'coordina %d %s (%s)',
                count($useCases),
                Text::pluralize(count($useCases), 'caso de uso', 'casos de uso'),
                Text::joinList(
                    array_map(
                        fn (string $u): string => $this->operation($u),
                        array_slice($useCases, 0, self::MAX_ITEMS),
                    ),
                ),
            );
        }

        if ($tables !== []) {
            $parts[] = sprintf(
                'persiste la información en %s %s',
                Text::pluralize(count($tables), 'la tabla', 'las tablas'),
                $this->codeList($tables),
            );
        }

        if ($parts === []) {
            $kinds = [];
            foreach ($files as $file) {
                foreach ($file->types as $type) {
                    $kinds[] = $type->kind === TypeKind::InterfaceType ? 'contratos' : 'clases';
                }
            }

            return $files === []
                ? 'Todavía no hay archivos de código analizables en este módulo.'
                : sprintf(
                    'Contiene %d %s de código%s.',
                    count($files),
                    Text::pluralize(count($files), 'archivo', 'archivos'),
                    $kinds === [] ? '' : ' con ' . Text::joinList(array_values(array_unique($kinds))),
                );
        }

        return Text::ucfirst(Text::joinList($parts)) . '.';
    }

    /**
     * @param list<string> $useCases
     */
    private function problem(Module $module, array $useCases): string
    {
        $features = [];
        $fixes = 0;

        foreach ($module->commits() as $commit) {
            $category = $commit->category();
            if ($category === ChangeCategory::Fix) {
                $fixes++;
            }

            $description = trim($commit->conventional()->description);
            if ($category === ChangeCategory::Feature && !$commit->conventional()->isNoise()) {
                $features[mb_strtolower($description)] = Markdown::inline($description);
            }
        }

        $sentences = [];
        if ($useCases !== []) {
            $sentences[] = sprintf(
                'Permite %s.',
                Text::joinList(
                    array_map(
                        fn (string $u): string => $this->operation($u),
                        array_slice($useCases, 0, self::MAX_ITEMS),
                    ),
                ),
            );
        }

        if ($features !== []) {
            $sentences[] = sprintf(
                'Funcionalidades incorporadas según el historial: %s.',
                implode('; ', array_slice(array_values($features), 0, 5)),
            );
        }

        if ($fixes > 0) {
            $sentences[] = $fixes === 1
                ? 'Se ha aplicado 1 corrección.'
                : sprintf('Se han aplicado %d correcciones.', $fixes);
        }

        if ($sentences === []) {
            $sentences[] = sprintf(
                'Centraliza los cambios de esta área del producto (%d %s registrados).',
                $module->commitCount(),
                Text::pluralize($module->commitCount(), 'commit', 'commits'),
            );
        }

        return implode(' ', $sentences);
    }

    /**
     * @param list<FileAnalysis> $files
     * @return list<string>
     */
    private function typesInLayer(array $files, Layer $layer): array
    {
        $names = [];
        foreach ($files as $file) {
            foreach ($file->types as $type) {
                if (
                    $type->kind === TypeKind::ClassType
                    && $this->classifier->classifyType($type, $file->path) === $layer
                ) {
                    $names[] = $type->name;
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    private function operation(string $useCase): string
    {
        $base = preg_replace(
            '/(UseCase|Interactor|CommandHandler|QueryHandler|Handler|Action|Service)$/',
            '',
            $useCase,
        ) ?? $useCase;

        return mb_strtolower(Text::humanize($base === '' ? $useCase : $base));
    }

    /**
     * @param list<string> $items
     */
    private function codeList(array $items): string
    {
        $shown = array_map(
            static fn (string $item): string => Markdown::code($item),
            array_slice($items, 0, self::MAX_ITEMS),
        );
        $rest = count($items) - count($shown);

        return Text::joinList($shown) . ($rest > 0 ? sprintf(' y %d más', $rest) : '');
    }

    /**
     * @param list<FileAnalysis> $files
     */
    private function stemOfFirst(array $files): string
    {
        return $files === [] ? 'módulo' : $files[0]->stem();
    }
}
