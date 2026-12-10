<?php

declare(strict_types=1);

namespace App\Application\Exception;

final class InvalidRequestException extends ApplicationException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
