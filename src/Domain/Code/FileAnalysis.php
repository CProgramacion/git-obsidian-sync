<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Resultado del análisis estático de un archivo fuente.
 */
final readonly class FileAnalysis
{
    /**
     * @param list<string> $imports
     * @param list<TypeDefinition> $types
     * @param list<FunctionInfo> $functions
     * @param list<CodeMarker> $markers
     * @param list<DataAccess> $dataAccesses
     * @param list<RouteDefinition> $routes
     * @param list<ApiCall> $apiCalls
     * @param list<string> $tablesDefined
     * @param list<string> $tablesReferenced
     * @param list<string> $dialectHints
     */
    public function __construct(
        public string $path,
        public Language $language,
        public ?string $namespace = null,
        public array $imports = [],
        public array $types = [],
        public array $functions = [],
        public array $markers = [],
        public array $dataAccesses = [],
        public array $routes = [],
        public array $apiCalls = [],
        public array $tablesDefined = [],
        public array $tablesReferenced = [],
        public array $dialectHints = [],
        public int $linesOfCode = 0,
        public ?string $parseError = null,
    ) {
    }

    public static function empty(string $path): self
    {
        return new self($path, Language::fromPath($path));
    }

    public function fileName(): string
    {
        $parts = explode('/', str_replace('\\', '/', $this->path));

        return (string) end($parts);
    }

    public function directory(): string
    {
        $position = strrpos(str_replace('\\', '/', $this->path), '/');

        return $position === false ? '' : substr($this->path, 0, $position);
    }

    /**
     * Nombre del archivo sin extensiones: "RespelList.test.tsx" -> "RespelList".
     */
    public function stem(): string
    {
        return explode('.', $this->fileName())[0];
    }

    public function isBlade(): bool
    {
        return str_ends_with(strtolower($this->path), '.blade.php');
    }

    public function isParsed(): bool
    {
        return $this->parseError === null;
    }

    public function hasStructure(): bool
    {
        return $this->types !== []
            || $this->functions !== []
            || $this->routes !== []
            || $this->tablesDefined !== [];
    }

    public function primaryType(): ?TypeDefinition
    {
        return $this->types[0] ?? null;
    }

    /**
     * @return list<FunctionInfo>
     */
    public function components(): array
    {
        return array_values(array_filter($this->functions, static fn (FunctionInfo $f): bool => $f->component));
    }

    /**
     * Todas las tablas mencionadas en el archivo (definidas, consultadas o mapeadas por un ORM).
     *
     * @return list<string>
     */
    public function tables(): array
    {
        $tables = [...$this->tablesDefined, ...$this->tablesReferenced];

        foreach ($this->dataAccesses as $access) {
            $tables = [...$tables, ...$access->tables];
        }

        foreach ($this->types as $type) {
            if ($type->tableName !== null) {
                $tables[] = $type->tableName;
            }
        }

        $tables = array_values(array_unique(array_filter($tables, static fn (string $t): bool => $t !== '')));
        sort($tables);

        return $tables;
    }
}
