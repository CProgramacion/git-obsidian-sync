<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class ConfigurationException extends ApplicationException
{
    public static function alreadyExists(string $path): self
    {
        return new self(sprintf('Ya existe una configuración en "%s". Usa --force para sobrescribirla.', $path));
    }

    public static function invalid(string $path, string $reason): self
    {
        return new self(sprintf('La configuración "%s" no es válida: %s', $path, $reason));
    }

    public static function notFound(string $path): self
    {
        return new self(sprintf('No existe la configuración "%s". Ejecuta "git-obsidian init" primero.', $path));
    }

    public static function unwritable(string $path, string $reason): self
    {
        return new self(sprintf('No se pudo guardar la configuración en "%s": %s', $path, $reason));
    }
}
