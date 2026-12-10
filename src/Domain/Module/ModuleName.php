<?php

declare(strict_types=1);

namespace App\Domain\Module;

use App\Domain\Shared\InvalidValueException;
use App\Domain\Shared\Text;

/**
 * Nombre canónico de un módulo o feature ("respel", "Respel" y "RESPEL" son el mismo módulo).
 */
final readonly class ModuleName
{
    private const MAX_LENGTH = 80;

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $words = Text::words(trim($raw));

        if ($words === []) {
            throw InvalidValueException::because(sprintf('"%s" no es un nombre de módulo válido.', $raw));
        }

        $normalized = implode('', array_map(self::normalizeWord(...), $words));

        if (mb_strlen($normalized) > self::MAX_LENGTH) {
            throw InvalidValueException::because(sprintf(
                'El nombre de módulo "%s" supera los %d caracteres permitidos.',
                $raw,
                self::MAX_LENGTH,
            ));
        }

        return new self($normalized);
    }

    public function value(): string
    {
        return $this->value;
    }

    /**
     * Clave de identidad: insensible a mayúsculas, acentos y separadores.
     */
    public function key(): string
    {
        return Text::key($this->value);
    }

    public function humanized(): string
    {
        return implode(' ', Text::words($this->value));
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function normalizeWord(string $word): string
    {
        $isUpper = mb_strtoupper($word) === $word && preg_match('/\p{Lu}/u', $word) === 1;

        if ($isUpper && mb_strlen($word) <= 4) {
            return $word;
        }

        if ($isUpper) {
            return Text::ucfirst(mb_strtolower($word));
        }

        return Text::ucfirst($word);
    }
}
