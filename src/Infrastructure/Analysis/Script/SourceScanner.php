<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Script;

/**
 * Escáner léxico mínimo para JavaScript/TypeScript: separa comentarios y literales de cadena del
 * código para que las expresiones regulares estructurales no encuentren falsos positivos dentro
 * de ellos. El texto enmascarado conserva longitud y saltos de línea (los offsets coinciden).
 */
final class SourceScanner
{
    public function scan(string $source): ScannedSource
    {
        $masked = $source;
        $comments = [];
        $strings = [];
        $length = strlen($source);
        $i = 0;

        while ($i < $length) {
            $char = $source[$i];
            $next = $source[$i + 1] ?? '';

            if ($char === '/' && $next === '/') {
                $end = strpos($source, "\n", $i);
                $end = $end === false ? $length : $end;
                $comments[] = [substr($source, $i, $end - $i), $i];
                $this->mask($masked, $i, $end);
                $i = $end;
                continue;
            }

            if ($char === '/' && $next === '*') {
                $end = strpos($source, '*/', $i + 2);
                $end = $end === false ? $length : $end + 2;
                $comments[] = [substr($source, $i, $end - $i), $i];
                $this->mask($masked, $i, $end);
                $i = $end;
                continue;
            }

            if ($char === '"' || $char === "'") {
                $end = $this->quotedEnd($source, $i, $char);
                $strings[] = [substr($source, $i + 1, max(0, $end - $i - 2)), $i];
                $this->mask($masked, $i, $end);
                $i = $end;
                continue;
            }

            if ($char === '`') {
                $end = $this->templateEnd($source, $i);
                $strings[] = [substr($source, $i + 1, max(0, $end - $i - 2)), $i];
                $this->mask($masked, $i, $end);
                $i = $end;
                continue;
            }

            $i++;
        }

        return new ScannedSource($source, $masked, $comments, $strings);
    }

    private function quotedEnd(string $source, int $start, string $quote): int
    {
        $length = strlen($source);

        for ($i = $start + 1; $i < $length; $i++) {
            $char = $source[$i];
            if ($char === '\\') {
                $i++;
                continue;
            }

            if ($char === $quote) {
                return $i + 1;
            }

            if ($char === "\n") {
                return $i;
            }
        }

        return $length;
    }

    private function templateEnd(string $source, int $start): int
    {
        $length = strlen($source);
        $depth = 0;

        for ($i = $start + 1; $i < $length; $i++) {
            $char = $source[$i];
            if ($char === '\\') {
                $i++;
                continue;
            }

            if ($depth === 0 && $char === '`') {
                return $i + 1;
            }

            if ($char === '$' && ($source[$i + 1] ?? '') === '{') {
                $depth++;
                $i++;
                continue;
            }

            if ($depth > 0 && $char === '{') {
                $depth++;
            } elseif ($depth > 0 && $char === '}') {
                $depth--;
            }
        }

        return $length;
    }

    private function mask(string &$masked, int $start, int $end): void
    {
        for ($i = $start; $i < $end; $i++) {
            if ($masked[$i] !== "\n") {
                $masked[$i] = ' ';
            }
        }
    }
}
