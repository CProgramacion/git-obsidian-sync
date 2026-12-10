<?php

declare(strict_types=1);

namespace App\Domain\Code;

use App\Domain\Shared\InvalidValueException;

/**
 * Clase, interfaz, trait, enum o tipo declarado en un archivo.
 */
final readonly class TypeDefinition
{
    /**
     * @param list<string> $implements nombres completos
     * @param list<MethodInfo> $methods
     * @param list<string> $dependencies tipos inyectados en el constructor (nombres completos)
     * @param list<string> $references otros tipos usados (new, llamadas estáticas, parámetros)
     */
    public function __construct(
        public string $name,
        public string $fullName,
        public TypeKind $kind,
        public ?string $extends = null,
        public array $implements = [],
        public array $methods = [],
        public array $dependencies = [],
        public array $references = [],
        public ?string $tableName = null,
        public bool $isAbstract = false,
        public bool $isFinal = false,
        public int $startLine = 1,
        public int $endLine = 1,
        public ?string $summary = null,
    ) {
        if (trim($name) === '') {
            throw InvalidValueException::because('Un tipo declarado necesita un nombre.');
        }
    }

    /**
     * Métodos públicos de negocio (sin constructor ni métodos mágicos).
     *
     * @return list<MethodInfo>
     */
    public function publicMethods(): array
    {
        return array_values(array_filter(
            $this->methods,
            static fn (MethodInfo $method): bool => $method->isPublic() && !$method->isMagic(),
        ));
    }

    public function method(string $name): ?MethodInfo
    {
        foreach ($this->methods as $method) {
            if (strcasecmp($method->name, $name) === 0) {
                return $method;
            }
        }

        return null;
    }

    public function namespace(): ?string
    {
        $position = strrpos($this->fullName, '\\');

        return $position === false ? null : substr($this->fullName, 0, $position);
    }

    public function extendsShortName(): ?string
    {
        if ($this->extends === null) {
            return null;
        }

        $parts = explode('\\', $this->extends);

        return end($parts) ?: null;
    }

    public function isInterface(): bool
    {
        return $this->kind === TypeKind::InterfaceType;
    }
}
