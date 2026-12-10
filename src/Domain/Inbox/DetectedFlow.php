<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

use App\Domain\Diagram\FlowDirection;
use App\Domain\Diagram\MermaidDiagram;
use App\Domain\Diagram\NodeShape;

/**
 * Flujo detectado en una nota (cadena de flechas o lista de pasos) listo para dibujarse.
 */
final readonly class DetectedFlow
{
    /**
     * @param list<string> $nodes etiquetas en orden de aparición
     * @param list<array{0: int, 1: int}> $edges índices de origen y destino en $nodes
     */
    public function __construct(
        public array $nodes,
        public array $edges,
        public int $firstLine,
        public int $lastLine,
        public FlowDirection $direction,
    ) {
    }

    public function toDiagram(): MermaidDiagram
    {
        $diagram = MermaidDiagram::flowchart($this->direction);
        $last = count($this->nodes) - 1;

        foreach ($this->nodes as $index => $label) {
            $shape = match (true) {
                $index === 0 && $this->direction === FlowDirection::TopDown => NodeShape::Stadium,
                $index === $last && $this->direction === FlowDirection::TopDown => NodeShape::Stadium,
                default => NodeShape::Rounded,
            };
            $diagram = $diagram->withNode('paso' . ($index + 1), $label, $shape);
        }

        foreach ($this->edges as [$from, $to]) {
            $diagram = $diagram->withEdge('paso' . ($from + 1), 'paso' . ($to + 1));
        }

        return $diagram;
    }

    public function overlaps(self $other): bool
    {
        return $this->firstLine <= $other->lastLine && $other->firstLine <= $this->lastLine;
    }
}
