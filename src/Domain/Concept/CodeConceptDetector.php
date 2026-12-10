<?php

declare(strict_types=1);

namespace App\Domain\Concept;

use App\Domain\Code\DataAccessKind;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\Layer;
use App\Domain\Code\LayerClassifier;
use App\Domain\Code\TypeKind;

/**
 * Detecta qué conceptos técnicos ilustra un conjunto de archivos para enlazarlos como [[WikiLinks]].
 */
final readonly class CodeConceptDetector
{
    public function __construct(private LayerClassifier $classifier = new LayerClassifier())
    {
    }

    /**
     * @param list<FileAnalysis> $files
     * @return list<Concept> en el orden del catálogo
     */
    public function detect(array $files): array
    {
        $signals = $this->signals($files);
        $found = [];

        $rules = [
            ConceptCatalog::CLEAN_ARCHITECTURE => count(array_intersect(
                $signals['layers'],
                [Layer::Controller->value, Layer::UseCase->value, Layer::Domain->value, Layer::Repository->value],
            )) >= 3 || $signals['cleanFolders'] >= 3,
            ConceptCatalog::DDD => $signals['dddNaming'] || ($signals['cleanFolders'] >= 2 && $signals['domainFolder']),
            ConceptCatalog::SOLID => $signals['interfaceInjection'] && $signals['implementations'],
            ConceptCatalog::POO => $signals['classes'] > 0,
            ConceptCatalog::DEPENDENCY_INJECTION => $signals['constructorInjection'],
            ConceptCatalog::REPOSITORY_PATTERN => in_array(Layer::Repository->value, $signals['layers'], true),
            ConceptCatalog::VALUE_OBJECT => $signals['valueObjects'],
            ConceptCatalog::CQRS => $signals['commandHandlers'] && $signals['queryHandlers'],
            ConceptCatalog::API_REST => $signals['routes'] || $signals['apiCalls'],
            ConceptCatalog::LARAVEL => $signals['laravel'],
            ConceptCatalog::ELOQUENT => $signals['eloquent'],
            ConceptCatalog::SYMFONY => $signals['symfony'],
            ConceptCatalog::PHP => in_array(Language::Php->value, $signals['languages'], true),
            ConceptCatalog::REACT => $signals['react'],
            ConceptCatalog::TYPESCRIPT => in_array(Language::TypeScript->value, $signals['languages'], true),
            ConceptCatalog::JAVASCRIPT => in_array(Language::JavaScript->value, $signals['languages'], true),
            ConceptCatalog::POSTGRESQL => in_array('postgresql', $signals['dialects'], true),
            ConceptCatalog::MYSQL => in_array('mysql', $signals['dialects'], true),
            ConceptCatalog::SQL => in_array(Language::Sql->value, $signals['languages'], true) || $signals['rawSql'],
        ];

        foreach (ConceptCatalog::all() as $concept) {
            if ($rules[$concept->name] ?? false) {
                $found[] = $concept;
            }
        }

        return $found;
    }

    /**
     * @param list<FileAnalysis> $files
     * @return array{
     *     layers: list<string>, languages: list<string>, dialects: list<string>, classes: int,
     *     cleanFolders: int, domainFolder: bool, dddNaming: bool, interfaceInjection: bool,
     *     implementations: bool, constructorInjection: bool, valueObjects: bool, commandHandlers: bool,
     *     queryHandlers: bool, routes: bool, apiCalls: bool, laravel: bool, eloquent: bool,
     *     symfony: bool, react: bool, rawSql: bool
     * }
     */
    private function signals(array $files): array
    {
        $layers = [];
        $languages = [];
        $dialects = [];
        $folders = [];
        $interfaces = [];
        $signals = [
            'classes' => 0,
            'dddNaming' => false,
            'interfaceInjection' => false,
            'implementations' => false,
            'constructorInjection' => false,
            'valueObjects' => false,
            'commandHandlers' => false,
            'queryHandlers' => false,
            'routes' => false,
            'apiCalls' => false,
            'laravel' => false,
            'eloquent' => false,
            'symfony' => false,
            'react' => false,
            'rawSql' => false,
        ];

        foreach ($files as $file) {
            $languages[$file->language->value] = true;
            foreach ($file->dialectHints as $dialect) {
                $dialects[$dialect] = true;
            }

            foreach (explode('/', mb_strtolower($file->path)) as $segment) {
                $folders[$segment] = true;
            }

            foreach ($file->types as $type) {
                if ($type->kind === TypeKind::InterfaceType) {
                    $interfaces[mb_strtolower($type->fullName)] = true;
                }
            }
        }

        foreach ($files as $file) {
            $fileLayer = $this->classifier->classifyFile($file);
            $layers[$fileLayer->value] = true;

            foreach ($file->imports as $import) {
                $signals['laravel'] = $signals['laravel'] || str_starts_with($import, 'Illuminate\\');
                $signals['symfony'] = $signals['symfony'] || str_starts_with($import, 'Symfony\\');
                $signals['react'] = $signals['react'] || $import === 'react' || str_starts_with($import, 'react-dom')
                    || str_starts_with($import, 'react/');
            }

            $signals['routes'] = $signals['routes'] || $file->routes !== [];
            $signals['apiCalls'] = $signals['apiCalls'] || $file->apiCalls !== [];
            $signals['react'] = $signals['react'] || $file->components() !== [];

            foreach ($file->dataAccesses as $access) {
                $signals['laravel'] = $signals['laravel'] || $access->kind === DataAccessKind::DbFacade
                    || $access->kind === DataAccessKind::Schema;
                $signals['rawSql'] = $signals['rawSql'] || $access->kind === DataAccessKind::RawSql;
            }

            foreach ($file->types as $type) {
                $layer = $this->classifier->classifyType($type, $file->path);
                $layers[$layer->value] = true;

                if ($type->kind === TypeKind::ClassType) {
                    $signals['classes']++;
                }

                $signals['eloquent'] = $signals['eloquent'] || $this->classifier->isEloquentModel($type);
                $signals['laravel'] = $signals['laravel'] || $this->classifier->isEloquentModel($type);
                $signals['constructorInjection'] = $signals['constructorInjection'] || $type->dependencies !== [];
                $signals['implementations'] = $signals['implementations'] || $type->implements !== [];
                $signals['dddNaming'] = $signals['dddNaming']
                    || preg_match('/(Aggregate|DomainEvent|ValueObject|Entity)$/', $type->name) === 1;
                $signals['commandHandlers'] = $signals['commandHandlers']
                    || str_ends_with($type->name, 'CommandHandler');
                $signals['queryHandlers'] = $signals['queryHandlers'] || str_ends_with($type->name, 'QueryHandler');
                $signals['valueObjects'] = $signals['valueObjects']
                    || str_ends_with($type->name, 'ValueObject')
                    || preg_match('#/(valueobjects?|value-objects)/#i', '/' . $file->path) === 1;

                foreach ($type->dependencies as $dependency) {
                    if (isset($interfaces[mb_strtolower($dependency)]) || str_ends_with($dependency, 'Interface')) {
                        $signals['interfaceInjection'] = true;
                    }
                }
            }
        }

        $cleanFolders = count(array_intersect(
            array_map('strval', array_keys($folders)),
            ['domain', 'application', 'infrastructure', 'presentation', 'usecases', 'usecase'],
        ));

        return [
            'layers' => array_map('strval', array_keys($layers)),
            'languages' => array_map('strval', array_keys($languages)),
            'dialects' => array_map('strval', array_keys($dialects)),
            'cleanFolders' => $cleanFolders,
            'domainFolder' => isset($folders['domain']),
        ] + $signals;
    }
}
