<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

/**
 * Da estructura de títulos a una nota cruda:
 * - extrae el título (primer H1, primer encabezado o primera línea corta);
 * - convierte etiquetas "Pendientes:" seguidas de una lista en encabezados "## Pendientes";
 * - degrada los H1 restantes a H2 y corrige saltos de nivel (H2 -> H4 pasa a H2 -> H3).
 */
final class HeadingStructurer
{
    private const MAX_TITLE_LENGTH = 80;

    public function structure(string $markdown, string $fallbackTitle): StructuredNote
    {
        $lines = explode("\n", rtrim($markdown, "\n"));
        [$title, $lines] = $this->extractTitle($lines);

        $lines = $this->labelsToHeadings($lines);
        $lines = $this->normalizeLevels($lines);

        $body = trim(implode("\n", $lines), "\n");

        return new StructuredNote($title ?? $fallbackTitle, $body === '' ? '' : $body . "\n");
    }

    /**
     * @param list<string> $lines
     * @return array{0: ?string, 1: list<string>}
     */
    private function extractTitle(array $lines): array
    {
        $kinds = FenceMap::kinds($lines);

        foreach ($lines as $index => $line) {
            if ($kinds[$index] !== FenceMap::TEXT) {
                return [null, $lines];
            }

            if (trim($line) === '') {
                continue;
            }

            $title = null;
            if (preg_match('/^#{1,6}\s+(.+?)\s*#*\s*$/u', $line, $match) === 1) {
                $title = $this->cleanTitle($match[1]);
            } elseif ($this->looksLikeTitle($line) && $this->hasContentAfter($lines, $index)) {
                $title = $this->cleanTitle($line);
            }

            if ($title === null || $title === '') {
                return [null, $lines];
            }

            unset($lines[$index]);

            return [$title, array_values($lines)];
        }

        return [null, $lines];
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private function labelsToHeadings(array $lines): array
    {
        $kinds = FenceMap::kinds($lines);
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            if ($kinds[$i] !== FenceMap::TEXT) {
                continue;
            }

            if (preg_match('/^(\p{Lu}[^:\n]{0,58}[^\s:]):\s*$/u', $lines[$i], $match) !== 1) {
                continue;
            }

            $next = $i + 1;
            while ($next < $count && trim($lines[$next]) === '') {
                $next++;
            }

            if ($next < $count && preg_match('/^\s*(?:[-*+]\s|\d+\.\s)/', $lines[$next]) === 1) {
                $lines[$i] = '## ' . $match[1];
            }
        }

        return $lines;
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private function normalizeLevels(array $lines): array
    {
        $kinds = FenceMap::kinds($lines);
        $previousLevel = 1;

        foreach ($lines as $index => $line) {
            if ($kinds[$index] !== FenceMap::TEXT || preg_match('/^(#{1,6})\s+(.*)$/u', $line, $match) !== 1) {
                continue;
            }

            $level = max(2, strlen($match[1]));
            $level = min($level, $previousLevel + 1);
            $previousLevel = $level;

            $lines[$index] = str_repeat('#', $level) . ' ' . trim($match[2]);
        }

        return $lines;
    }

    /**
     * Una nota de una sola línea no se queda sin cuerpo: esa línea es su contenido, no su título.
     *
     * @param list<string> $lines
     */
    private function hasContentAfter(array $lines, int $index): bool
    {
        foreach (array_slice($lines, $index + 1) as $line) {
            if (trim($line) !== '') {
                return true;
            }
        }

        return false;
    }

    private function looksLikeTitle(string $line): bool
    {
        $trimmed = trim($line);

        return mb_strlen($trimmed) <= self::MAX_TITLE_LENGTH
            && preg_match('/^(?:[-*+]\s|[>|]|\d+[.)]\s|!\[|<|\[[ xX]\])/u', $trimmed) !== 1;
    }

    private function cleanTitle(string $title): string
    {
        $title = trim($title);
        $title = preg_replace('/^(\*\*|__|\*|_)(.+)\1$/u', '$2', $title) ?? $title;
        $title = preg_replace('/^t[ií]tulo\s*:\s*/iu', '', $title) ?? $title;
        $title = rtrim($title, " \t.:;,");

        return trim(preg_replace('/\s+/u', ' ', $title) ?? $title);
    }
}
