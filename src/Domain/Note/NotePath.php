<?php

declare(strict_types=1);

namespace App\Domain\Note;

use App\Domain\Shared\InvalidValueException;
use App\Domain\Shared\Text;

/**
 * Construcción segura de rutas relativas dentro de la bóveda.
 */
final class NotePath
{
    private const FORBIDDEN = ['\\', '/', ':', '*', '?', '"', '<', '>', '|', '#', '^', '[', ']'];

    private const MAX_SEGMENT_LENGTH = 120;

    private function __construct()
    {
    }

    /**
     * Une segmentos de carpeta (que pueden contener "/") y valida que la ruta resultante sea segura.
     */
    public static function join(string ...$segments): string
    {
        $parts = [];
        foreach ($segments as $segment) {
            foreach (explode('/', str_replace('\\', '/', $segment)) as $piece) {
                $piece = trim($piece);
                if ($piece !== '' && $piece !== '.') {
                    $parts[] = $piece;
                }
            }
        }

        $path = implode('/', $parts);
        self::assertSafe($path);

        return $path;
    }

    /**
     * Limpia un nombre de archivo o carpeta para que sea válido en Obsidian y en cualquier sistema.
     */
    public static function sanitizeSegment(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $clean = str_replace(self::FORBIDDEN, ' ', $clean);
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '', " .\t");
        $clean = Text::truncate($clean, self::MAX_SEGMENT_LENGTH);

        return $clean === '' ? 'Sin título' : $clean;
    }

    public static function assertSafe(string $relativePath): void
    {
        $normalized = str_replace('\\', '/', $relativePath);

        if (
            $normalized === ''
            || str_starts_with($normalized, '/')
            || preg_match('/^[A-Za-z]:/', $normalized) === 1
            || in_array('..', explode('/', $normalized), true)
        ) {
            throw InvalidValueException::because(sprintf(
                'La ruta "%s" no es una ruta relativa segura dentro de la bóveda.',
                $relativePath,
            ));
        }
    }
}
