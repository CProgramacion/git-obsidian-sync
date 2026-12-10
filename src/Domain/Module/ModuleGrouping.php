<?php

declare(strict_types=1);

namespace App\Domain\Module;

use App\Domain\Git\Commit;
use App\Domain\Shared\Text;

/**
 * Resultado de agrupar el historial en módulos.
 */
final readonly class ModuleGrouping
{
    /**
     * @param array<string, Module> $modules indexados por ModuleName::key()
     * @param list<Commit> $unassigned
     * @param list<string> $sharedPaths archivos transversales que no se atribuyen a un único módulo
     */
    public function __construct(
        private array $modules,
        private array $unassigned = [],
        private array $sharedPaths = [],
    ) {
    }

    /**
     * @return list<Module> ordenados alfabéticamente
     */
    public function modules(): array
    {
        $modules = array_values($this->modules);
        usort($modules, static fn (Module $a, Module $b): int => strcmp($a->name()->key(), $b->name()->key()));

        return $modules;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn (Module $module): string => $module->name()->value(), $this->modules());
    }

    public function find(string $name): ?Module
    {
        return $this->modules[Text::key($name)] ?? null;
    }

    public function moduleOfPath(string $path): ?Module
    {
        foreach ($this->modules() as $module) {
            if ($module->owns($path)) {
                return $module;
            }
        }

        return null;
    }

    /**
     * @return list<Commit>
     */
    public function unassigned(): array
    {
        return $this->unassigned;
    }

    /**
     * @return list<string>
     */
    public function sharedPaths(): array
    {
        return $this->sharedPaths;
    }

    public function count(): int
    {
        return count($this->modules);
    }

    public function isEmpty(): bool
    {
        return $this->modules === [];
    }
}
