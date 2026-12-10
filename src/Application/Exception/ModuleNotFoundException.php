<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class ModuleNotFoundException extends ApplicationException
{
    /**
     * @param list<string> $available
     */
    public static function named(string $name, array $available): self
    {
        return new self(sprintf(
            'No se encontró el módulo "%s". Módulos disponibles: %s.',
            $name,
            $available === [] ? '(ninguno)' : implode(', ', $available),
        ));
    }
}
