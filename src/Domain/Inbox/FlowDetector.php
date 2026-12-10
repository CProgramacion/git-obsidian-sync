<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

use App\Domain\Diagram\FlowDirection;
use App\Domain\Shared\Text;

/**
 * Detecta flujos en texto libre para convertirlos en diagramas Mermaid conceptuales:
 *
 * - cadenas de flechas: "Usuario -> Controlador -> Caso de uso -> Repositorio" (o →, =>, ⇒);
 * - listas numeradas de 3 o más pasos precedidas de palabras como "flujo", "proceso" o "pasos".
 */
final class FlowDetector
{
    private const ARROW = '/\s*(?:-{1,2}>|→|⇒|⟶|=>)\s*/u';

    private const KEYWORDS = '/\b(flujo|proceso|pasos|procedimiento|workflow|pipeline|ciclo|secuencia|etapas)\b/u';

    private const MAX_LABEL_LENGTH = 60;

    /**
     * @return list<DetectedFlow>
     */
    public function detect(string $markdown): array
    {
        $lines = explode("\n", $markdown);
        $kinds = FenceMap::kinds($lines);

        $flows = [];
        foreach ([...$this->stepLists($lines, $kinds), ...$this->arrowChains($lines, $kinds)] as $flow) {
            foreach ($flows as $existing) {
                if ($existing->overlaps($flow)) {
                    continue 2;
                }
            }

            $flows[] = $flow;
        }

        usort($flows, static fn (DetectedFlow $a, DetectedFlow $b): int => $a->firstLine <=> $b->firstLine);

        return $flows;
    }

    /**
     * @param list<string> $lines
     * @param list<string> $kinds
     * @return list<DetectedFlow>
     */
    private function arrowChains(array $lines, array $kinds): array
    {
        $flows = [];
        $block = [];

        foreach ($lines as $index => $line) {
            $chain = $kinds[$index] === FenceMap::TEXT ? $this->chain($line) : null;

            if ($chain !== null) {
                $block[$index] = $chain;
                continue;
            }

            $flow = $this->flowFromChains($block);
            if ($flow !== null) {
                $flows[] = $flow;
            }
            $block = [];
        }

        $flow = $this->flowFromChains($block);
        if ($flow !== null) {
            $flows[] = $flow;
        }

        return $flows;
    }

    /**
     * @param array<int, list<string>> $block línea => etiquetas de la cadena
     */
    private function flowFromChains(array $block): ?DetectedFlow
    {
        $edgeCount = array_sum(array_map(static fn (array $chain): int => count($chain) - 1, $block));
        if ($block === [] || $edgeCount < 2) {
            return null;
        }

        $nodes = [];
        $index = [];
        $edges = [];

        foreach ($block as $chain) {
            $previous = null;
            foreach ($chain as $label) {
                $key = mb_strtolower($label);
                if (!isset($index[$key])) {
                    $index[$key] = count($nodes);
                    $nodes[] = $label;
                }

                if ($previous !== null) {
                    $edges[] = [$previous, $index[$key]];
                }
                $previous = $index[$key];
            }
        }

        $lineNumbers = array_keys($block);

        return new DetectedFlow($nodes, $edges, min($lineNumbers), max($lineNumbers), FlowDirection::LeftRight);
    }

    /**
     * @return list<string>|null
     */
    private function chain(string $line): ?array
    {
        if (str_contains($line, '`') || str_contains($line, '$') || str_contains($line, '::')) {
            return null;
        }

        $text = preg_replace('/^\s*(?:>\s*)*(?:[-*+]\s+|\d+[.)]\s+)?/u', '', $line) ?? $line;
        $parts = preg_split(self::ARROW, $text);

        if ($parts === false || count($parts) < 2) {
            return null;
        }

        $labels = [];
        foreach ($parts as $part) {
            $label = $this->cleanLabel($part);
            if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH || preg_match('/\p{L}/u', $label) !== 1) {
                return null;
            }
            $labels[] = $label;
        }

        return $labels;
    }

    /**
     * @param list<string> $lines
     * @param list<string> $kinds
     * @return list<DetectedFlow>
     */
    private function stepLists(array $lines, array $kinds): array
    {
        $flows = [];
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            if ($kinds[$i] !== FenceMap::TEXT || !$this->introducesFlow($lines[$i])) {
                continue;
            }

            $steps = [];
            $last = $i;
            for ($j = $i + 1; $j < $count && $kinds[$j] === FenceMap::TEXT; $j++) {
                if (trim($lines[$j]) === '') {
                    if ($steps !== []) {
                        break;
                    }
                    continue;
                }

                if (preg_match('/^\s{0,3}\d+[.)]\s+(.+)$/u', $lines[$j], $match) !== 1) {
                    break;
                }

                $steps[] = Text::truncate($this->cleanLabel($match[1]), 50);
                $last = $j;
            }

            if (count($steps) >= 3) {
                $edges = [];
                for ($k = 1, $total = count($steps); $k < $total; $k++) {
                    $edges[] = [$k - 1, $k];
                }

                $flows[] = new DetectedFlow($steps, $edges, $i, $last, FlowDirection::TopDown);
                $i = $last;
            }
        }

        return $flows;
    }

    private function introducesFlow(string $line): bool
    {
        $trimmed = trim($line);
        if ($trimmed === '' || mb_strlen($trimmed) > 100) {
            return false;
        }

        return preg_match(self::KEYWORDS, mb_strtolower(Text::stripAccents($trimmed))) === 1;
    }

    private function cleanLabel(string $label): string
    {
        $label = trim($label);
        $label = preg_replace('/^(\*\*|__|\*|_)(.+)\1$/u', '$2', $label) ?? $label;
        $label = preg_replace('/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/u', '$1', $label) ?? $label;

        return trim(rtrim($label, ' .,;:'));
    }
}
