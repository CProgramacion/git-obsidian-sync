<?php

declare(strict_types=1);

namespace App\Domain\Code;

use App\Domain\Shared\InvalidValueException;

/**
 * Método de una clase con sus métricas (líneas y complejidad ciclomática).
 */
final readonly class MethodInfo
{
    /**
     * @param list<string> $parameters fragmentos "Tipo $nombre"
     */
    public function __construct(
        public string $name,
        public Visibility $visibility,
        public array $parameters = [],
        public ?string $returnType = null,
        public int $startLine = 1,
        public int $endLine = 1,
        public int $complexity = 1,
        public bool $isStatic = false,
        public bool $isAbstract = false,
        public ?string $summary = null,
    ) {
        if ($startLine < 1 || $endLine < $startLine) {
            throw InvalidValueException::because(sprintf('Rango de líneas inválido para el método %s.', $name));
        }

        if ($complexity < 1) {
            throw InvalidValueException::because(sprintf('La complejidad del método %s debe ser >= 1.', $name));
        }
    }

    public function lineCount(): int
    {
        return $this->endLine - $this->startLine + 1;
    }

    public function isConstructor(): bool
    {
        return strtolower($this->name) === '__construct';
    }

    public function isMagic(): bool
    {
        return str_starts_with($this->name, '__');
    }

    public function isPublic(): bool
    {
        return $this->visibility === Visibility::Public;
    }

    public function signature(): string
    {
        $signature = sprintf('%s(%s)', $this->name, implode(', ', $this->parameters));

        return $this->returnType === null ? $signature : $signature . ': ' . $this->returnType;
    }
}
