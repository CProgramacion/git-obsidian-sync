<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

/**
 * Limpia notas crudas: finales de línea, espacios sobrantes, viñetas heterogéneas, listas
 * numeradas con paréntesis, casillas sin viñeta, encabezados sin espacio y líneas en blanco
 * repetidas. Los bloques de código nunca se modifican.
 */
final class MarkdownCleaner
{
    public function clean(string $markdown): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $markdown);
        if (str_starts_with($text, "\u{FEFF}")) {
            $text = substr($text, 3);
        }

        $lines = explode("\n", $text);
        $kinds = FenceMap::kinds($lines);

        $cleaned = [];
        foreach ($lines as $index => $line) {
            $cleaned[] = match ($kinds[$index]) {
                FenceMap::TEXT => $this->cleanLine($line),
                FenceMap::CODE => $line,
                default => rtrim($line),
            };
        }

        return $this->normalizeSpacing($cleaned);
    }

    private function cleanLine(string $line): string
    {
        $line = rtrim(str_replace(["\u{00A0}", "\t"], [' ', '    '], $line));

        if (preg_match('/^\s*([-*_])(\s*\1){2,}\s*$/', $line) === 1) {
            return '---';
        }

        $replacements = [
            '/^(\s*)[*+•·▪●◦‣–—]\s+/u' => '$1- ',
            '/^(\s*)(\d+)\)\s+/' => '$1$2. ',
            '/^(\s*)- \[\]\s*/' => '$1- [ ] ',
            '/^(\s*)\[( |x|X)\]\s*/' => '$1- [$2] ',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $line = preg_replace($pattern, $replacement, $line) ?? $line;
        }

        if (
            preg_match('/^(#{1,6})([^\s#].*)$/u', $line, $match) === 1
            && preg_match('/^\p{Lu}/u', $match[2]) === 1
            && str_contains($match[2], ' ')
        ) {
            $line = $match[1] . ' ' . $match[2];
        }

        return $line;
    }

    /**
     * Colapsa líneas en blanco repetidas y deja aire antes y después de encabezados y bloques de código.
     *
     * @param list<string> $lines
     */
    private function normalizeSpacing(array $lines): string
    {
        $kinds = FenceMap::kinds($lines);
        $result = [];
        $previous = 'start';

        foreach ($lines as $index => $line) {
            $kind = $kinds[$index];

            if ($kind === FenceMap::TEXT && trim($line) === '') {
                if ($previous !== 'start' && $previous !== 'blank') {
                    $result[] = '';
                    $previous = 'blank';
                }
                continue;
            }

            $isHeading = $kind === FenceMap::TEXT && preg_match('/^#{1,6}\s/', $line) === 1;
            $startsBlock = $isHeading || $kind === FenceMap::OPEN;
            $followsBlock = ($previous === 'heading' || $previous === FenceMap::CLOSE)
                && $kind !== FenceMap::CODE && $kind !== FenceMap::CLOSE;

            if (($startsBlock || $followsBlock) && $previous !== 'start' && $previous !== 'blank') {
                $result[] = '';
            }

            $result[] = $line;
            $previous = $isHeading ? 'heading' : $kind;
        }

        while ($result !== [] && trim((string) end($result)) === '') {
            array_pop($result);
        }

        return implode("\n", $result) . "\n";
    }
}
