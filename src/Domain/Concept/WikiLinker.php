<?php

declare(strict_types=1);

namespace App\Domain\Concept;

/**
 * Inserta [[WikiLinks]] a conceptos técnicos en texto Markdown.
 *
 * - Solo enlaza la primera aparición de cada concepto (convención de Obsidian para no saturar).
 * - Nunca toca bloques de código, código en línea, enlaces existentes, URLs, HTML ni encabezados.
 * - Dentro de tablas escapa la barra del alias ("[[Clean Architecture\|arquitectura limpia]]").
 */
final readonly class WikiLinker
{
    private const PROTECTED_INLINE = '/(`+)(?:(?!\1).)+\1|!?\[\[[^\]]*\]\]|!?\[[^\]]*\]\([^)]*\)|<[^>\n]+>|'
        . 'https?:\/\/\S+|\$[^$\n]+\$/u';

    /**
     * @param list<Concept> $concepts
     */
    public function __construct(private array $concepts = [])
    {
    }

    public static function withDefaultCatalog(): self
    {
        return new self(ConceptCatalog::all());
    }

    public function link(string $markdown): LinkedText
    {
        $linked = [];
        $output = [];
        $inFence = false;
        $fence = '';

        foreach (explode("\n", $markdown) as $line) {
            if (preg_match('/^\s*(`{3,}|~{3,})/', $line, $match) === 1) {
                if (!$inFence) {
                    $inFence = true;
                    $fence = $match[1];
                } elseif (str_starts_with(trim($line), $fence)) {
                    $inFence = false;
                }

                $output[] = $line;
                continue;
            }

            if ($inFence || preg_match('/^\s{0,3}#{1,6}\s/', $line) === 1 || preg_match('/^\s*<!--/', $line) === 1) {
                $output[] = $line;
                continue;
            }

            $output[] = $this->linkLine($line, $linked, str_starts_with(ltrim($line), '|'));
        }

        return new LinkedText(implode("\n", $output), array_values($linked));
    }

    /**
     * @param array<string, Concept> $linked
     */
    private function linkLine(string $line, array &$linked, bool $insideTable): string
    {
        if (preg_match_all(self::PROTECTED_INLINE, $line, $protected, PREG_OFFSET_CAPTURE) === false) {
            return $line;
        }

        $protectedRanges = [];
        foreach ($protected[0] as [$text, $offset]) {
            $protectedRanges[] = [$offset, $offset + strlen($text)];
        }

        $result = '';
        $cursor = 0;
        foreach ($protectedRanges as [$start, $end]) {
            $result .= $this->linkFree(substr($line, $cursor, $start - $cursor), $linked, $insideTable);
            $result .= substr($line, $start, $end - $start);
            $cursor = $end;
        }

        return $result . $this->linkFree(substr($line, $cursor), $linked, $insideTable);
    }

    /**
     * @param array<string, Concept> $linked
     */
    private function linkFree(string $text, array &$linked, bool $insideTable): string
    {
        if ($text === '') {
            return '';
        }

        $result = '';
        $offset = 0;

        while (true) {
            $best = null;

            foreach ($this->concepts as $concept) {
                if (isset($linked[$concept->name])) {
                    continue;
                }

                if (preg_match($concept->regex(), $text, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
                    [$matchedText, $position] = $match[0];
                    if ($best === null || $position < $best['position']) {
                        $best = ['concept' => $concept, 'text' => $matchedText, 'position' => $position];
                    }
                }
            }

            if ($best === null) {
                break;
            }

            $result .= substr($text, $offset, $best['position'] - $offset);
            $result .= $best['concept']->link($best['text'], $insideTable);
            $offset = $best['position'] + strlen($best['text']);
            $linked[$best['concept']->name] = $best['concept'];
        }

        return $result . substr($text, $offset);
    }
}
