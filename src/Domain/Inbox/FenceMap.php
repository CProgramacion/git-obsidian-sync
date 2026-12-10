<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

/**
 * Clasifica cada línea de un Markdown según pertenezca o no a un bloque de código delimitado
 * (``` o ~~~), para que ninguna transformación toque su contenido.
 */
final class FenceMap
{
    public const TEXT = 'text';
    public const OPEN = 'open';
    public const CODE = 'code';
    public const CLOSE = 'close';

    private function __construct()
    {
    }

    /**
     * @param list<string> $lines
     * @return list<string> una de las constantes TEXT, OPEN, CODE o CLOSE por línea
     */
    public static function kinds(array $lines): array
    {
        $kinds = [];
        $inFence = false;
        $fenceChar = '';
        $fenceLength = 0;

        foreach ($lines as $line) {
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})(.*)$/', $line, $match) === 1) {
                $char = $match[1][0];
                $length = strlen($match[1]);

                if (!$inFence) {
                    $inFence = true;
                    $fenceChar = $char;
                    $fenceLength = $length;
                    $kinds[] = self::OPEN;
                    continue;
                }

                if ($char === $fenceChar && $length >= $fenceLength && trim($match[2]) === '') {
                    $inFence = false;
                    $kinds[] = self::CLOSE;
                    continue;
                }
            }

            $kinds[] = $inFence ? self::CODE : self::TEXT;
        }

        return $kinds;
    }

    /**
     * @param list<string> $lines
     * @return list<bool> true si la línea pertenece a un bloque de código (vallas incluidas)
     */
    public static function of(array $lines): array
    {
        return array_map(static fn (string $kind): bool => $kind !== self::TEXT, self::kinds($lines));
    }
}
