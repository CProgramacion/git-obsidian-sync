<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

use App\Domain\Shared\InvalidValueException;
use App\Domain\Shared\Text;

/**
 * Value Object inmutable que representa un flowchart de Mermaid siempre válido.
 *
 * Garantías de validez:
 * - los nodos se identifican internamente con IDs seguros ("n_" + [A-Za-z0-9_]), lo que evita
 *   palabras reservadas como "end" y los conectores ambiguos "o"/"x";
 * - todas las etiquetas van entre comillas y escapadas con entidades de Mermaid (#quot;, #lt;...);
 * - las aristas solo pueden unir nodos existentes y los subgrafos se abren y cierran siempre.
 */
final readonly class MermaidDiagram
{
    private const MAX_ID_LENGTH = 60;

    private const ESCAPES = [
        '#' => '#35;',
        '"' => '#quot;',
        '<' => '#lt;',
        '>' => '#gt;',
        '`' => '#96;',
        '&' => '#amp;',
        '|' => '#124;',
    ];

    /**
     * @param array<string, MermaidNode> $nodes indexados por clave lógica
     * @param list<MermaidEdge> $edges
     * @param array<string, MermaidSubgraph> $subgraphs indexados por clave lógica
     */
    private function __construct(
        private FlowDirection $direction,
        private array $nodes = [],
        private array $edges = [],
        private array $subgraphs = [],
    ) {
    }

    public static function flowchart(FlowDirection $direction = FlowDirection::TopDown): self
    {
        return new self($direction);
    }

    public function withSubgraph(string $key, string $label): self
    {
        if (isset($this->subgraphs[$key])) {
            return $this;
        }

        $subgraphs = $this->subgraphs;
        $subgraphs[$key] = new MermaidSubgraph($this->uniqueId('sg_', $key), $label);

        return new self($this->direction, $this->nodes, $this->edges, $subgraphs);
    }

    public function withNode(
        string $key,
        string $label,
        NodeShape $shape = NodeShape::Rectangle,
        ?string $subgraphKey = null,
        ?string $idHint = null,
    ): self {
        if (isset($this->nodes[$key])) {
            return $this;
        }

        $subgraphId = null;
        if ($subgraphKey !== null) {
            $subgraph = $this->subgraphs[$subgraphKey] ?? throw InvalidValueException::because(sprintf(
                'El subgrafo "%s" no existe en el diagrama.',
                $subgraphKey,
            ));
            $subgraphId = $subgraph->id;
        }

        $nodes = $this->nodes;
        $nodes[$key] = new MermaidNode($this->uniqueId('n_', $idHint ?? $key), $label, $shape, $subgraphId);

        return new self($this->direction, $nodes, $this->edges, $this->subgraphs);
    }

    public function withEdge(
        string $fromKey,
        string $toKey,
        ?string $label = null,
        EdgeStyle $style = EdgeStyle::Solid,
    ): self {
        $from = $this->nodes[$fromKey] ?? throw InvalidValueException::because(sprintf(
            'No se puede crear una arista desde "%s": el nodo no existe.',
            $fromKey,
        ));
        $to = $this->nodes[$toKey] ?? throw InvalidValueException::because(sprintf(
            'No se puede crear una arista hacia "%s": el nodo no existe.',
            $toKey,
        ));

        if ($from->id === $to->id) {
            return $this;
        }

        $edge = new MermaidEdge($from->id, $to->id, $label === null || trim($label) === '' ? null : $label, $style);
        foreach ($this->edges as $existing) {
            if ($existing->sameAs($edge)) {
                return $this;
            }
        }

        return new self($this->direction, $this->nodes, [...$this->edges, $edge], $this->subgraphs);
    }

    public function hasNode(string $key): bool
    {
        return isset($this->nodes[$key]);
    }

    public function nodeCount(): int
    {
        return count($this->nodes);
    }

    public function edgeCount(): int
    {
        return count($this->edges);
    }

    public function isEmpty(): bool
    {
        return $this->nodes === [];
    }

    public function direction(): FlowDirection
    {
        return $this->direction;
    }

    /**
     * @return list<MermaidNode>
     */
    public function nodes(): array
    {
        return array_values($this->nodes);
    }

    /**
     * @return list<MermaidEdge>
     */
    public function edges(): array
    {
        return $this->edges;
    }

    public function render(): string
    {
        $lines = ['flowchart ' . $this->direction->value];

        foreach ($this->subgraphs as $subgraph) {
            $members = array_filter($this->nodes, static fn (MermaidNode $n): bool => $n->subgraphId === $subgraph->id);
            if ($members === []) {
                continue;
            }

            $lines[] = sprintf('    subgraph %s["%s"]', $subgraph->id, self::escapeLabel($subgraph->label));
            foreach ($members as $node) {
                $lines[] = '        ' . $this->renderNode($node);
            }
            $lines[] = '    end';
        }

        foreach ($this->nodes as $node) {
            if ($node->subgraphId === null) {
                $lines[] = '    ' . $this->renderNode($node);
            }
        }

        foreach ($this->edges as $edge) {
            $lines[] = $edge->label === null
                ? sprintf('    %s %s %s', $edge->from, $edge->style->arrow(), $edge->to)
                : sprintf(
                    '    %s %s|"%s"| %s',
                    $edge->from,
                    $edge->style->arrow(),
                    self::escapeLabel($edge->label),
                    $edge->to,
                );
        }

        return implode("\n", $lines);
    }

    public function toMarkdown(): string
    {
        return "```mermaid\n" . $this->render() . "\n```";
    }

    public static function escapeLabel(string $label): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $label) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        return $clean === '' ? '(sin nombre)' : strtr($clean, self::ESCAPES);
    }

    private function renderNode(MermaidNode $node): string
    {
        return $node->id . $node->shape->wrap('"' . self::escapeLabel($node->label) . '"');
    }

    private function uniqueId(string $prefix, string $key): string
    {
        $base = preg_replace('/[^A-Za-z0-9_]+/', '_', Text::stripAccents($key)) ?? '';
        $base = trim($base, '_');
        $base = $base === '' ? 'nodo' : $base;

        if (strlen($base) > self::MAX_ID_LENGTH) {
            $base = substr($base, 0, self::MAX_ID_LENGTH - 9) . '_' . Text::shortHash($key, 8);
        }

        $taken = [];
        foreach ($this->nodes as $node) {
            $taken[$node->id] = true;
        }
        foreach ($this->subgraphs as $subgraph) {
            $taken[$subgraph->id] = true;
        }

        $candidate = $prefix . $base;
        $suffix = 2;
        while (isset($taken[$candidate])) {
            $candidate = $prefix . $base . '_' . $suffix;
            $suffix++;
        }

        return $candidate;
    }
}
