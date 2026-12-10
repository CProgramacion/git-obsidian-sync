<?php

declare(strict_types=1);

namespace App\Domain\Git;

use App\Domain\Shared\InvalidValueException;

/**
 * Identificador de un commit (SHA-1 de 40 o SHA-256 de 64 caracteres, o su abreviatura).
 */
final readonly class CommitHash
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $hash): self
    {
        $normalized = strtolower(trim($hash));

        if (preg_match('/^[0-9a-f]{7,64}$/', $normalized) !== 1) {
            throw InvalidValueException::because(sprintf(
                '"%s" no es un hash de commit válido: se esperan entre 7 y 64 caracteres hexadecimales.',
                $hash,
            ));
        }

        return new self($normalized);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function short(int $length = 7): string
    {
        if ($length < 4) {
            throw InvalidValueException::because('La abreviatura de un hash debe tener al menos 4 caracteres.');
        }

        return substr($this->value, 0, $length);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Indica si este hash coincide con una abreviatura (o el hash completo) dada.
     */
    public function matches(string $prefix): bool
    {
        $prefix = strtolower(trim($prefix));

        return strlen($prefix) >= 4 && str_starts_with($this->value, $prefix);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
