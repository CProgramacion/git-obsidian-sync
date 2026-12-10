<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Utilidades de texto puras (sin dependencias de extensiones opcionales como intl).
 */
final class Text
{
    private const ACCENTS = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
        'À' => 'A', 'È' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U',
        'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u',
        'Â' => 'A', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U',
        'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o',
        'Ä' => 'A', 'Ë' => 'E', 'Ï' => 'I', 'Ö' => 'O',
        'ã' => 'a', 'õ' => 'o', 'Ã' => 'A', 'Õ' => 'O', 'ç' => 'c', 'Ç' => 'C',
    ];

    private function __construct()
    {
    }

    /**
     * Separa un identificador en palabras: CamelCase, snake_case, kebab-case, espacios y puntos.
     *
     * @return list<string>
     */
    public static function words(string $identifier): array
    {
        $spaced = preg_replace(
            ['/(\p{Ll}|\p{N})(\p{Lu})/u', '/(\p{Lu}+)(\p{Lu}\p{Ll})/u'],
            ['$1 $2', '$1 $2'],
            $identifier,
        ) ?? $identifier;

        $parts = preg_split('/[^\p{L}\p{N}]+/u', $spaced, -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : $parts;
    }

    /**
     * "RegistrarResiduoUseCase" -> "Registrar residuo use case" (conserva acrónimos como API o SQL).
     */
    public static function humanize(string $identifier): string
    {
        $result = [];
        foreach (self::words($identifier) as $index => $word) {
            if (self::isAcronym($word)) {
                $result[] = $word;
                continue;
            }

            $lower = mb_strtolower($word);
            $result[] = $index === 0 ? self::ucfirst($lower) : $lower;
        }

        return implode(' ', $result);
    }

    public static function ucfirst(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($value, 0, 1)) . mb_substr($value, 1);
    }

    public static function lcfirst(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return mb_strtolower(mb_substr($value, 0, 1)) . mb_substr($value, 1);
    }

    public static function stripAccents(string $value): string
    {
        return strtr($value, self::ACCENTS);
    }

    /**
     * Clave de comparación: minúsculas, sin acentos y sin separadores.
     */
    public static function key(string $value): string
    {
        return mb_strtolower(implode('', self::words(self::stripAccents($value))));
    }

    public static function slug(string $value): string
    {
        $ascii = mb_strtolower(self::stripAccents($value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '';

        return trim($slug, '-');
    }

    public static function truncate(string $value, int $maxLength): string
    {
        if ($maxLength < 2 || mb_strlen($value) <= $maxLength) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $maxLength - 1)) . '…';
    }

    public static function shortHash(string $value, int $length = 8): string
    {
        return substr(hash('sha256', $value), 0, max(4, $length));
    }

    /**
     * Une elementos en español: "a", "a y b", "a, b y c".
     *
     * @param list<string> $items
     */
    public static function joinList(array $items, string $conjunction = 'y'): string
    {
        $items = array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
        $count = count($items);

        if ($count === 0) {
            return '';
        }

        if ($count === 1) {
            return $items[0];
        }

        $last = array_pop($items);

        return implode(', ', $items) . ' ' . $conjunction . ' ' . $last;
    }

    public static function pluralize(int $count, string $singular, string $plural): string
    {
        return $count === 1 ? $singular : $plural;
    }

    private static function isAcronym(string $word): bool
    {
        return mb_strlen($word) > 1
            && mb_strtoupper($word) === $word
            && preg_match('/\p{Lu}/u', $word) === 1;
    }
}
