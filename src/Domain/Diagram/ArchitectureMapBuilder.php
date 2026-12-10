<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\Layer;
use App\Domain\Code\LayerClassifier;
use App\Domain\Code\ResponsibilityInferrer;
use App\Domain\Code\RouteDefinition;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;

/**
 * Servicio de dominio que dibuja el "mapa de arquitectura vivo" de un módulo a partir de las
 * conexiones reales del código: rutas → controladores, inyección por constructor, instanciaciones,
 * implementaciones de interfaces, llamadas HTTP del frontend y tablas de base de datos.
 */
final readonly class ArchitectureMapBuilder
{
    public const MAX_DOMAIN_NODES = 8;

    private const SUBGRAPHS = [
        'vista' => 'Vista / Endpoint',
        'controlador' => 'Controlador',
        'caso-de-uso' => 'Caso de Uso',
        'dominio' => 'Dominio',
        'repositorio' => 'Repositorio',
        'base-de-datos' => 'Base de Datos',
    ];

    private const COLLAPSED_DOMAIN = 'dominio:agrupado';

    public function __construct(private LayerClassifier $classifier = new LayerClassifier())
    {
    }

    /**
     * @param list<FileAnalysis> $files archivos del módulo
     * @param list<FileAnalysis> $routeFiles archivos de rutas del proyecto (para enlazar endpoints)
     */
    public function build(array $files, array $routeFiles = []): MermaidDiagram
    {
        $diagram = MermaidDiagram::flowchart(FlowDirection::TopDown);
        foreach (self::SUBGRAPHS as $key => $label) {
            $diagram = $diagram->withSubgraph($key, $label);
        }

        $types = $this->collectTypes($files);
        $collapseDomain = count(array_filter($types, static fn (array $t): bool => $t['layer'] === Layer::Domain))
            > self::MAX_DOMAIN_NODES;

        $diagram = $this->addTypeNodes($diagram, $types, $collapseDomain);
        [$diagram, $viewNodes] = $this->addViewNodes($diagram, $files);
        [$diagram, $endpoints] = $this->addRoutes($diagram, $types, $files, $routeFiles, $collapseDomain);
        $diagram = $this->addApiCalls($diagram, $files, $viewNodes, $endpoints);
        $diagram = $this->addTypeEdges($diagram, $types, $collapseDomain);
        $diagram = $this->addTables($diagram, $files, $types, $viewNodes, $collapseDomain);

        if ($diagram->isEmpty()) {
            $diagram = $diagram->withNode('vacio', 'Sin componentes de arquitectura detectados', NodeShape::Rounded);
        }

        return $diagram;
    }

    /**
     * Rutas declaradas en el módulo más las rutas globales que apuntan a sus controladores.
     *
     * @param list<FileAnalysis> $files
     * @param list<FileAnalysis> $routeFiles
     * @return list<RouteDefinition>
     */
    public function routesForModule(array $files, array $routeFiles = []): array
    {
        $types = $this->collectTypes($files);
        $routes = [];

        foreach ($files as $file) {
            foreach ($file->routes as $route) {
                $routes[] = $route;
            }
        }

        foreach ($routeFiles as $file) {
            foreach ($file->routes as $route) {
                if ($this->resolveController($route, $types) !== null) {
                    $routes[] = $route;
                }
            }
        }

        return $routes;
    }

    /**
     * @param list<FileAnalysis> $files
     * @return array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}>
     */
    private function collectTypes(array $files): array
    {
        $types = [];

        foreach ($files as $file) {
            foreach ($file->types as $type) {
                $layer = $this->classifier->classifyType($type, $file->path);
                $isScriptContract = $file->language->isScript() && $type->kind !== TypeKind::ClassType;
                if (!$layer->isArchitectural() || $type->kind === TypeKind::TypeAlias || $isScriptContract) {
                    continue;
                }

                $types[$this->typeKey($type, $file)] = ['type' => $type, 'layer' => $layer, 'file' => $file];
            }
        }

        return $types;
    }

    /**
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     */
    private function addTypeNodes(MermaidDiagram $diagram, array $types, bool $collapseDomain): MermaidDiagram
    {
        uasort($types, static fn (array $a, array $b): int => [$a['layer']->order(), $a['type']->name]
            <=> [$b['layer']->order(), $b['type']->name]);

        $domainCount = 0;
        foreach ($types as $key => $entry) {
            $layer = $entry['layer'];

            if ($layer === Layer::Domain && $collapseDomain) {
                $domainCount++;
                continue;
            }

            $diagram = $diagram->withNode(
                $key,
                $entry['type']->name,
                $this->shapeFor($entry['type'], $layer),
                $this->subgraphFor($layer),
                $entry['type']->name,
            );
        }

        if ($collapseDomain) {
            $diagram = $diagram->withNode(
                self::COLLAPSED_DOMAIN,
                sprintf('Modelo de dominio (%d clases)', $domainCount),
                NodeShape::Hexagon,
                'dominio',
            );
        }

        return $diagram;
    }

    /**
     * @param list<FileAnalysis> $files
     * @return array{0: MermaidDiagram, 1: array<string, list<string>>} diagrama y nodos de vista por archivo
     */
    private function addViewNodes(MermaidDiagram $diagram, array $files): array
    {
        $viewNodes = [];

        foreach ($files as $file) {
            if ($this->classifier->classifyFile($file) !== Layer::View) {
                continue;
            }

            $components = $file->components();
            if ($components !== []) {
                foreach ($components as $component) {
                    $key = 'vista:' . $file->path . '#' . $component->name;
                    $diagram = $diagram->withNode(
                        $key,
                        $component->name,
                        NodeShape::Rounded,
                        'vista',
                        $component->name,
                    );
                    $viewNodes[$file->path][] = $key;
                }

                continue;
            }

            if ($file->isBlade() || $file->apiCalls !== [] || $file->dataAccesses !== []) {
                $key = 'vista:' . $file->path;
                $diagram = $diagram->withNode($key, $file->fileName(), NodeShape::Rounded, 'vista', $file->stem());
                $viewNodes[$file->path][] = $key;
            }
        }

        return [$diagram, $viewNodes];
    }

    /**
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     * @param list<FileAnalysis> $files
     * @param list<FileAnalysis> $routeFiles
     * @return array{0: MermaidDiagram, 1: array<string, string>} diagrama y endpoints (ruta normalizada => clave)
     */
    private function addRoutes(
        MermaidDiagram $diagram,
        array $types,
        array $files,
        array $routeFiles,
        bool $collapseDomain,
    ): array {
        $endpoints = [];
        $moduleRoutes = [];
        foreach ($files as $file) {
            foreach ($file->routes as $route) {
                $moduleRoutes[] = $route;
            }
        }

        $globalRoutes = [];
        foreach ($routeFiles as $file) {
            foreach ($file->routes as $route) {
                $globalRoutes[] = $route;
            }
        }

        foreach ([...$moduleRoutes, ...$globalRoutes] as $index => $route) {
            $isModuleRoute = $index < count($moduleRoutes);
            $controllerKey = $this->resolveController($route, $types);

            if ($controllerKey === null && !$isModuleRoute) {
                continue;
            }

            $endpointKey = 'endpoint:' . $route->method . ' ' . $route->normalizedPath();
            $diagram = $diagram->withNode(
                $endpointKey,
                $route->label(),
                NodeShape::Parallelogram,
                'vista',
                $route->method . ' ' . $route->normalizedPath(),
            );
            $endpoints[$route->method . ' ' . $route->normalizedPath()] = $endpointKey;

            if ($controllerKey !== null) {
                $target = $this->nodeKey($controllerKey, $types, $collapseDomain);
                $diagram = $diagram->withEdge($endpointKey, $target, $route->action);
            }
        }

        return [$diagram, $endpoints];
    }

    /**
     * @param list<FileAnalysis> $files
     * @param array<string, list<string>> $viewNodes
     * @param array<string, string> $endpoints
     */
    private function addApiCalls(
        MermaidDiagram $diagram,
        array $files,
        array $viewNodes,
        array $endpoints,
    ): MermaidDiagram {
        foreach ($files as $file) {
            $sources = $viewNodes[$file->path] ?? [];
            if ($sources === [] || $file->apiCalls === []) {
                continue;
            }

            foreach ($file->apiCalls as $call) {
                $path = $call->normalizedPath();
                $endpointKey = $endpoints[$call->method . ' ' . $path]
                    ?? $endpoints['ANY ' . $path]
                    ?? $this->endpointByPath($endpoints, $path);

                if ($endpointKey === null) {
                    $endpointKey = 'endpoint:' . $call->method . ' ' . $path;
                    $diagram = $diagram->withNode(
                        $endpointKey,
                        $call->label(),
                        NodeShape::Parallelogram,
                        'vista',
                        $call->method . ' ' . $path,
                    );
                    $endpoints[$call->method . ' ' . $path] = $endpointKey;
                }

                foreach ($sources as $source) {
                    $diagram = $diagram->withEdge($source, $endpointKey, $call->method);
                }
            }
        }

        return $diagram;
    }

    /**
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     */
    private function addTypeEdges(MermaidDiagram $diagram, array $types, bool $collapseDomain): MermaidDiagram
    {
        foreach ($types as $key => $entry) {
            $type = $entry['type'];
            $from = $this->nodeKey($key, $types, $collapseDomain);

            foreach ([...$type->dependencies, ...$type->references] as $dependency) {
                $targetKey = $this->lookup($dependency, $types);
                if ($targetKey === null) {
                    continue;
                }

                $diagram = $diagram->withEdge($from, $this->nodeKey($targetKey, $types, $collapseDomain));
            }

            foreach ($type->implements as $interface) {
                $targetKey = $this->lookup($interface, $types);
                if ($targetKey !== null) {
                    $diagram = $diagram->withEdge(
                        $from,
                        $this->nodeKey($targetKey, $types, $collapseDomain),
                        'implementa',
                        EdgeStyle::Dotted,
                    );
                }
            }

            if ($type->extends !== null) {
                $parentKey = $this->lookup($type->extends, $types);
                if ($parentKey !== null) {
                    $diagram = $diagram->withEdge(
                        $from,
                        $this->nodeKey($parentKey, $types, $collapseDomain),
                        'extiende',
                        EdgeStyle::Dotted,
                    );
                }
            }
        }

        return $diagram;
    }

    /**
     * @param list<FileAnalysis> $files
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     * @param array<string, list<string>> $viewNodes
     */
    private function addTables(
        MermaidDiagram $diagram,
        array $files,
        array $types,
        array $viewNodes,
        bool $collapseDomain,
    ): MermaidDiagram {
        foreach ($files as $file) {
            if ($this->classifier->classifyFile($file) === Layer::Database) {
                foreach ($file->tablesDefined as $table) {
                    $diagram = $this->withTable($diagram, $table);
                }
            }
        }

        foreach ($types as $key => $entry) {
            $type = $entry['type'];
            $file = $entry['file'];
            $tables = [];

            if ($type->tableName !== null) {
                $tables[] = $type->tableName;
            } elseif ($this->classifier->isEloquentModel($type)) {
                $tables[] = ResponsibilityInferrer::conventionalTable($type->name);
            }

            if ($file->primaryType() === $type) {
                foreach ($file->dataAccesses as $access) {
                    if ($access->kind->isQuery()) {
                        $tables = [...$tables, ...$access->tables];
                    }
                }
                $tables = [...$tables, ...$file->tablesReferenced];
            }

            foreach (array_unique($tables) as $table) {
                $diagram = $this->withTable($diagram, $table);
                $diagram = $diagram->withEdge(
                    $this->nodeKey($key, $types, $collapseDomain),
                    'tabla:' . mb_strtolower($table),
                );
            }
        }

        foreach ($files as $file) {
            foreach ($viewNodes[$file->path] ?? [] as $viewNode) {
                foreach ($file->dataAccesses as $access) {
                    foreach ($access->tables as $table) {
                        $diagram = $this->withTable($diagram, $table);
                        $diagram = $diagram->withEdge($viewNode, 'tabla:' . mb_strtolower($table));
                    }
                }
            }
        }

        return $diagram;
    }

    private function withTable(MermaidDiagram $diagram, string $table): MermaidDiagram
    {
        return $diagram->withNode(
            'tabla:' . mb_strtolower($table),
            $table,
            NodeShape::Database,
            'base-de-datos',
            'tabla ' . $table,
        );
    }

    /**
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     */
    private function resolveController(RouteDefinition $route, array $types): ?string
    {
        if ($route->controller === null) {
            return null;
        }

        $direct = $this->lookup($route->controller, $types);
        if ($direct !== null) {
            return $direct;
        }

        $short = $route->controllerShortName();
        $matches = array_keys(array_filter(
            $types,
            static fn (array $entry): bool => $entry['type']->name === $short,
        ));

        return count($matches) === 1 ? (string) $matches[0] : null;
    }

    /**
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     */
    private function lookup(string $fullName, array $types): ?string
    {
        $key = 'tipo:' . mb_strtolower(ltrim($fullName, '\\'));

        return isset($types[$key]) ? $key : null;
    }

    /**
     * @param array<string, array{type: TypeDefinition, layer: Layer, file: FileAnalysis}> $types
     */
    private function nodeKey(string $typeKey, array $types, bool $collapseDomain): string
    {
        if ($collapseDomain && ($types[$typeKey]['layer'] ?? null) === Layer::Domain) {
            return self::COLLAPSED_DOMAIN;
        }

        return $typeKey;
    }

    /**
     * @param array<string, string> $endpoints
     */
    private function endpointByPath(array $endpoints, string $path): ?string
    {
        foreach ($endpoints as $signature => $key) {
            if (str_ends_with($signature, ' ' . $path)) {
                return $key;
            }
        }

        return null;
    }

    private function typeKey(TypeDefinition $type, FileAnalysis $file): string
    {
        return $file->language === Language::Php
            ? 'tipo:' . mb_strtolower(ltrim($type->fullName, '\\'))
            : 'tipo:' . $file->path . '#' . $type->name;
    }

    private function shapeFor(TypeDefinition $type, Layer $layer): NodeShape
    {
        if ($type->isInterface()) {
            return NodeShape::Stadium;
        }

        return match ($layer) {
            Layer::UseCase => NodeShape::Rounded,
            Layer::Domain => NodeShape::Hexagon,
            Layer::Repository => NodeShape::Subroutine,
            default => NodeShape::Rectangle,
        };
    }

    private function subgraphFor(Layer $layer): ?string
    {
        return match ($layer) {
            Layer::View, Layer::Endpoint => 'vista',
            Layer::Controller => 'controlador',
            Layer::UseCase => 'caso-de-uso',
            Layer::Domain => 'dominio',
            Layer::Repository => 'repositorio',
            Layer::Database => 'base-de-datos',
            default => null,
        };
    }
}
