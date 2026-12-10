<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class VaultNotConfiguredException extends ApplicationException
{
    public static function forRepository(string $repository): self
    {
        return new self(sprintf(
            'No hay una bóveda de Obsidian configurada para "%s". Usa --vault=/ruta/boveda o ejecuta '
            . '"git-obsidian init --vault=/ruta/boveda" en el repositorio.',
            $repository,
        ));
    }

    public static function withoutRepository(): self
    {
        return new self(
            'Indica la bóveda con --vault=/ruta/boveda o ejecuta el comando dentro de un repositorio inicializado.',
        );
    }
}
