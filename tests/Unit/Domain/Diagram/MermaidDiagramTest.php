<?php

declare(strict_types=1);

use App\Domain\Diagram\EdgeStyle;
use App\Domain\Diagram\FlowDirection;
use App\Domain\Diagram\MermaidDiagram;
use App\Domain\Diagram\NodeShape;
use App\Domain\Shared\InvalidValueException;
use Tests\Support\MermaidSyntaxValidator;

describe('MermaidDiagram', function (): void {
    it('renderiza un flowchart válido con subgrafos, formas y aristas', function (): void {
        $diagram = MermaidDiagram::flowchart()
            ->withSubgraph('vista', 'Vista / Endpoint')
            ->withNode('endpoint', 'GET /api/respel', NodeShape::Parallelogram, 'vista')
            ->withNode('App\\RespelController', 'RespelController')
            ->withNode('tabla', 'respel', NodeShape::Database)
            ->withEdge('endpoint', 'App\\RespelController', 'index')
            ->withEdge('App\\RespelController', 'tabla', null, EdgeStyle::Dotted);

        expect($diagram->render())->toBe(implode("\n", [
            'flowchart TD',
            '    subgraph sg_vista["Vista / Endpoint"]',
            '        n_endpoint[/"GET /api/respel"/]',
            '    end',
            '    n_App_RespelController["RespelController"]',
            '    n_tabla[("respel")]',
            '    n_endpoint -->|"index"| n_App_RespelController',
            '    n_App_RespelController -.-> n_tabla',
        ]))->and(MermaidSyntaxValidator::errors($diagram->render()))->toBe([]);
    });

    it('escapa etiquetas peligrosas con entidades de Mermaid', function (string $label, string $escaped): void {
        expect(MermaidDiagram::escapeLabel($label))->toBe($escaped);
    })->with([
        ['dice "hola"', 'dice #quot;hola#quot;'],
        ['<b>x</b>', '#lt;b#gt;x#lt;/b#gt;'],
        ['C# & F#', 'C#35; #amp; F#35;'],
        ['a|b', 'a#124;b'],
        ['`code`', '#96;code#96;'],
        ["dos\nlíneas\t ", 'dos líneas'],
        ['', '(sin nombre)'],
    ]);

    it('genera IDs seguros aunque las claves sean palabras reservadas', function (): void {
        $diagram = MermaidDiagram::flowchart(FlowDirection::LeftRight);
        foreach (['end', 'graph', 'subgraph', 'o', 'x', 'ñandú', 'a-b', 'a_b', str_repeat('largo', 30)] as $key) {
            $diagram = $diagram->withNode($key, $key);
        }

        $ids = array_map(static fn ($node): string => $node->id, $diagram->nodes());

        expect($ids)->toContain('n_end', 'n_nandu', 'n_a_b', 'n_a_b_2')
            ->and(count(array_unique($ids)))->toBe(9)
            ->and(max([0, ...array_map('strlen', $ids)]))->toBeLessThanOrEqual(62)
            ->and(MermaidSyntaxValidator::errors($diagram->render()))->toBe([]);
    });

    it('es inmutable, idempotente y deduplica aristas', function (): void {
        $base = MermaidDiagram::flowchart()->withNode('a', 'A')->withNode('b', 'B');
        $withEdge = $base->withEdge('a', 'b')->withEdge('a', 'b')->withEdge('a', 'a');

        expect($base->edgeCount())->toBe(0)
            ->and($withEdge->edgeCount())->toBe(1)
            ->and($withEdge->withNode('a', 'Otra etiqueta')->nodeCount())->toBe(2)
            ->and($withEdge->hasNode('a'))->toBeTrue()
            ->and($withEdge->toMarkdown())->toStartWith("```mermaid\nflowchart TD")
            ->and($withEdge->toMarkdown())->toEndWith("\n```");
    });

    it('impide aristas hacia nodos inexistentes y subgrafos desconocidos', function (callable $build): void {
        $build();
    })->with([
        'origen' => [fn () => MermaidDiagram::flowchart()->withNode('a', 'A')->withEdge('x', 'a')],
        'destino' => [fn () => MermaidDiagram::flowchart()->withNode('a', 'A')->withEdge('a', 'x')],
        'subgrafo' => [fn () => MermaidDiagram::flowchart()->withNode('a', 'A', NodeShape::Rectangle, 'nope')],
    ])->throws(InvalidValueException::class);

    it('omite subgrafos vacíos y usa pistas de ID', function (): void {
        $diagram = MermaidDiagram::flowchart()
            ->withSubgraph('vacio', 'Vacío')
            ->withNode(
                'tipo:app\\x\\respelcontroller',
                'RespelController',
                NodeShape::Rectangle,
                null,
                'RespelController',
            );

        expect($diagram->render())->not->toContain('subgraph')
            ->and($diagram->render())->toContain('n_RespelController["RespelController"]')
            ->and($diagram->direction())->toBe(FlowDirection::TopDown)
            ->and($diagram->isEmpty())->toBeFalse();
    });
});
