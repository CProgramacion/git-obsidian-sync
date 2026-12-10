<?php

declare(strict_types=1);

namespace App\Domain\Code;

use App\Domain\Shared\InvalidValueException;

/**
 * Función de primer nivel (PHP o TypeScript), incluidos componentes y hooks de React.
 */
final readonly class FunctionInfo
{
    /**
     * @param list<string> $parameters
     */
    public function __construct(
        public string $name,
        public array $parameters = [],
        public ?string $returnType = null,
        public int $startLine = 1,
        public int $endLine = 1,
        public int $complexity = 1,
        public bool $exported = false,
        public bool $component = false,
        public bool $hook = false,
        public ?string $summary = null,
    ) {
        if ($startLine < 1 || $endLine < $startLine) {
            throw InvalidValueException::because(sprintf('Rango de líneas inválido para la función %s.', $name));
        }

        if ($complexity < 1) {
            throw InvalidValueException::because(sprintf('La complejidad de la función %s debe ser >= 1.', $name));
        }
    }

    public function lineCount(): int
    {
        return $this->endLine - $this->startLine + 1;
    }

    public function signature(): string
    {
        $signature = sprintf('%s(%s)', $this->name, implode(', ', $this->parameters));

        return $this->returnType === null ? $signature : $signature . ': ' . $this->returnType;
    }
}
