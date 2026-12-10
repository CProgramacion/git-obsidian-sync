<?php

declare(strict_types=1);

namespace App\Domain\Module;

use App\Domain\Shared\InvalidValueException;

/**
 * Regla de agrupación por ruta con un marcador {module}, p. ej. "app/Modules/{module}/**".
 *
 * El patrón se interpreta como prefijo de directorio: "src/features/{module}" agrupa todo lo que
 * cuelga de src/features/<Modulo>/. Admite comodines "*" (un segmento) y "**" (cualquier ruta).
 */
final readonly class ModulePathRule
{
    private const PLACEHOLDER = '{module}';

    private function __construct(
        private string $pattern,
        private string $regex,
    ) {
    }

    public static function fromPattern(string $pattern): self
    {
        $normalized = trim(str_replace('\\', '/', trim($pattern)), '/');

        if (substr_count($normalized, self::PLACEHOLDER) !== 1) {
            throw InvalidValueException::because(sprintf(
                'La regla de módulos "%s" debe contener exactamente un marcador %s.',
                $pattern,
                self::PLACEHOLDER,
            ));
        }

        $withoutTrailingGlob = preg_replace('#(/\*\*?)+$#', '', $normalized) ?? $normalized;
        [$prefix, $suffix] = explode(self::PLACEHOLDER, $withoutTrailingGlob, 2);

        $regex = '#^' . self::globToRegex($prefix) . '(?<module>[^/]+)' . self::globToRegex($suffix) . '/#i';

        return new self($normalized, $regex);
    }

    public function pattern(): string
    {
        return $this->pattern;
    }

    /**
     * Devuelve el segmento de ruta que identifica al módulo, o null si la ruta no encaja.
     */
    public function match(string $path): ?string
    {
        return $this->captures($path)['module'] ?? null;
    }

    /**
     * Directorio raíz del módulo para la ruta dada, p. ej. "app/Modules/Respel".
     */
    public function rootFor(string $path): ?string
    {
        $root = $this->captures($path)['root'] ?? null;

        return $root === null ? null : rtrim($root, '/');
    }

    /**
     * @return array{module?: string, root?: string}
     */
    private function captures(string $path): array
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        if (preg_match($this->regex, $path, $matches) !== 1 || !isset($matches['module'])) {
            return [];
        }

        $module = $matches['module'];
        if (str_starts_with($module, '.')) {
            return [];
        }

        return ['module' => $module, 'root' => $matches[0]];
    }

    private static function globToRegex(string $glob): string
    {
        $regex = '';
        $length = strlen($glob);

        for ($i = 0; $i < $length; $i++) {
            $char = $glob[$i];

            if ($char === '*') {
                if (($glob[$i + 1] ?? '') === '*') {
                    $regex .= '.*';
                    $i++;
                    continue;
                }

                $regex .= '[^/]*';
                continue;
            }

            $regex .= preg_quote($char, '#');
        }

        return $regex;
    }
}
