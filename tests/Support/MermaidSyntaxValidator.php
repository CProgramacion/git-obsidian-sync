<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Validador estructural del subconjunto de Mermaid que genera la herramienta (flowchart con
 * subgrafos, nodos con etiquetas entrecomilladas y aristas). Verifica cabecera, IDs seguros y no
 * reservados, etiquetas sin comillas, "<", ">" ni acentos graves sin escapar, subgrafos balanceados
 * y aristas que solo unen nodos declarados.
 */
final class MermaidSyntaxValidator
{
    private const RESERVED = [
        'end', 'graph', 'subgraph', 'flowchart', 'style', 'classdef', 'class', 'click', 'linkstyle', 'default',
        'call', 'href', 'direction',
    ];

    private const LABEL = '"[^"]*"';

    /**
     * @return list<string> errores encontrados (vacío si el diagrama es válido)
     */
    public static function errors(string $diagram): array
    {
        $lines = array_values(array_filter(
            array_map('rtrim', explode("\n", trim($diagram))),
            static fn (string $line): bool => trim($line) !== '',
        ));

        $errors = [];
        if (preg_match('/^flowchart (TD|TB|LR|RL|BT)$/', $lines[0] ?? '') !== 1) {
            $errors[] = 'Cabecera "flowchart <dirección>" ausente o inválida.';
        }

        $label = self::LABEL;
        $shapes = [
            '\[' . $label . '\]', '\(' . $label . '\)', '\(\[' . $label . '\]\)', '\[\[' . $label . '\]\]',
            '\[\(' . $label . '\)\]', '\(\(' . $label . '\)\)', '\{\{' . $label . '\}\}', '\[\/' . $label . '\/\]',
            '\{' . $label . '\}',
        ];
        $nodePattern = '/^(?<id>[A-Za-z_][A-Za-z0-9_]*)(?<shape>' . implode('|', $shapes) . ')$/';
        $edgePattern = '/^(?<from>[A-Za-z_]\w*) (?:-->|-\.->|==>)(?:\|' . $label . '\|)? (?<to>[A-Za-z_]\w*)$/';
        $subgraphPattern = '/^subgraph (?<id>[A-Za-z_]\w*)\[' . $label . '\]$/';

        $declared = [];
        $edges = [];
        $depth = 0;

        foreach (array_slice($lines, 1) as $number => $line) {
            $trimmed = trim($line);
            $context = sprintf('línea %d ("%s")', $number + 2, $trimmed);

            if ($trimmed === 'end') {
                $depth--;
                if ($depth < 0) {
                    $errors[] = 'Cierre "end" sin subgraph en ' . $context;
                }
                continue;
            }

            if (preg_match($subgraphPattern, $trimmed, $match) === 1) {
                $depth++;
                $errors = [...$errors, ...self::checkId($match['id'], $declared, $context)];
                $declared[$match['id']] = true;
                $errors = [...$errors, ...self::checkLabels($trimmed, $context)];
                continue;
            }

            if (preg_match($nodePattern, $trimmed, $match) === 1) {
                $errors = [...$errors, ...self::checkId($match['id'], $declared, $context)];
                $declared[$match['id']] = true;
                $errors = [...$errors, ...self::checkLabels($trimmed, $context)];
                continue;
            }

            if (preg_match($edgePattern, $trimmed, $match) === 1) {
                $edges[] = [$match['from'], $match['to'], $context];
                $errors = [...$errors, ...self::checkLabels($trimmed, $context)];
                continue;
            }

            $errors[] = 'Sintaxis no reconocida en ' . $context;
        }

        if ($depth !== 0) {
            $errors[] = 'Subgrafos sin cerrar.';
        }

        foreach ($edges as [$from, $to, $context]) {
            if (!isset($declared[$from]) || !isset($declared[$to])) {
                $errors[] = 'Arista hacia un nodo no declarado en ' . $context;
            }
        }

        return $errors;
    }

    /**
     * @return list<string> bloques ```mermaid encontrados en un Markdown
     */
    public static function blocks(string $markdown): array
    {
        preg_match_all('/```mermaid\n(.*?)\n```/s', $markdown, $matches);

        return $matches[1];
    }

    /**
     * @param array<string, true> $declared
     * @return list<string>
     */
    private static function checkId(string $id, array $declared, string $context): array
    {
        $errors = [];
        if (in_array(strtolower($id), self::RESERVED, true)) {
            $errors[] = sprintf('ID reservado "%s" en %s', $id, $context);
        }

        if (isset($declared[$id])) {
            $errors[] = sprintf('ID duplicado "%s" en %s', $id, $context);
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function checkLabels(string $line, string $context): array
    {
        preg_match_all('/"([^"]*)"/', $line, $labels);
        foreach ($labels[1] as $content) {
            if (preg_match('/[<>`]/', $content) === 1) {
                return ['Etiqueta con caracteres sin escapar en ' . $context];
            }
        }

        return [];
    }
}
