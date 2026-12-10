<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class VaultAccessException extends ApplicationException
{
    public static function cannotWrite(string $path, string $reason): self
    {
        return new self(sprintf('No se pudo escribir "%s" en la bóveda: %s', $path, $reason));
    }

    public static function cannotRead(string $path): self
    {
        return new self(sprintf('No se pudo leer "%s" de la bóveda.', $path));
    }

    public static function outsideVault(string $path): self
    {
        return new self(sprintf('La ruta "%s" queda fuera de la bóveda.', $path));
    }
}
