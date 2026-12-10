<?php

declare(strict_types=1);

namespace App\Domain\Module;

/**
 * Pertenencia estructural de una ruta a un módulo (por regla explícita o por estructura de carpetas).
 */
final readonly class ModuleOwnership
{
    public function __construct(
        public ModuleName $name,
        public string $root,
        public bool $explicit,
    ) {
    }
}
