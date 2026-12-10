<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class RepositoryNotFoundException extends ApplicationException
{
    public static function at(string $path): self
    {
        return new self(sprintf(
            '"%s" no es un repositorio Git. Indica uno con --repo=/ruta/al/repositorio o ejecuta el comando dentro '
                . 'de él.',
            $path,
        ));
    }
}
