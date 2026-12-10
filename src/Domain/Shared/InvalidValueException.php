<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use InvalidArgumentException;

/**
 * Se lanza cuando un valor no respeta las invariantes del dominio.
 */
final class InvalidValueException extends InvalidArgumentException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
