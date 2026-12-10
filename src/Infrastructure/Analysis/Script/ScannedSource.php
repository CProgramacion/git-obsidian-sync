<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Script;

/**
 * Código fuente con comentarios y cadenas identificados.
 */
final readonly class ScannedSource
{
    /**
     * @param list<array{0: string, 1: int}> $comments texto y offset
     * @param list<array{0: string, 1: int}> $strings contenido (sin comillas) y offset de la comilla
     */
    public function __construct(
        public string $original,
        public string $masked,
        public array $comments,
        public array $strings,
    ) {
    }

    public function lineAt(int $offset): int
    {
        return substr_count($this->original, "\n", 0, max(0, min($offset, strlen($this->original)))) + 1;
    }

    /**
     * Offset del cierre que empareja la apertura indicada ("{" o "("), ignorando cadenas y comentarios.
     */
    public function matching(int $open): ?int
    {
        $openChar = $this->masked[$open] ?? '';
        $closeChar = match ($openChar) {
            '{' => '}',
            '(' => ')',
            '[' => ']',
            default => null,
        };

        if ($closeChar === null) {
            return null;
        }

        $depth = 0;
        $length = strlen($this->masked);
        for ($i = $open; $i < $length; $i++) {
            $char = $this->masked[$i];
            if ($char === $openChar) {
                $depth++;
            } elseif ($char === $closeChar) {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * Literal de cadena que empieza en el offset dado (o tras espacios), si lo hay.
     */
    public function stringAt(int $offset): ?string
    {
        $length = strlen($this->original);
        while ($offset < $length && ctype_space($this->original[$offset])) {
            $offset++;
        }

        foreach ($this->strings as [$content, $start]) {
            if ($start === $offset) {
                return $content;
            }
        }

        return null;
    }
}
