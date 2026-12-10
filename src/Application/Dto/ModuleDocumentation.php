<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Application\Config\ProjectConfig;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\RouteDefinition;
use App\Domain\Concept\Concept;
use App\Domain\Diagram\MermaidDiagram;
use App\Domain\Module\Module;

/**
 * Todo lo necesario para redactar la nota de un módulo.
 */
final readonly class ModuleDocumentation
{
    /**
     * @param list<FileAnalysis> $files
     * @param list<RouteDefinition> $routes rutas que apuntan a controladores del módulo
     * @param list<Concept> $concepts
     */
    public function __construct(
        public ProjectConfig $config,
        public Module $module,
        public string $notePath,
        public string $revision,
        public array $files,
        public array $routes,
        public MermaidDiagram $diagram,
        public array $concepts,
        public ?string $readme = null,
    ) {
    }
}
