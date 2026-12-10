<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class GitOperationException extends ApplicationException
{
    public static function failed(string $command, string $error): self
    {
        return new self(sprintf('Falló el comando git "%s": %s', $command, trim($error)));
    }

    public static function unknownRevision(string $revision): self
    {
        return new self(sprintf('La rama o revisión "%s" no existe en el repositorio.', $revision));
    }

    public static function invalidArgument(string $argument): self
    {
        return new self(sprintf('El valor "%s" no es válido para git.', $argument));
    }
}
