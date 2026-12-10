<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Marcadores de deuda en comentarios.
 */
enum MarkerType: string
{
    case Todo = 'TODO';
    case Fixme = 'FIXME';
    case Hack = 'HACK';
    case Xxx = 'XXX';
    case Deprecated = '@deprecated';

    public static function fromToken(string $token): ?self
    {
        $token = trim($token);

        return strtolower($token) === '@deprecated' ? self::Deprecated : self::tryFrom(strtoupper($token));
    }

    /**
     * Expresión regular que captura el marcador y el texto que lo acompaña.
     */
    public static function pattern(): string
    {
        return '/(?<![\w@])(?<marker>TODO|FIXME|HACK|XXX|@deprecated)\b[:\s-]*(?<text>.*)$/';
    }
}
