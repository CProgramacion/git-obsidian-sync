<?php

declare(strict_types=1);

namespace App\Application\Exception;

use RuntimeException;

/**
 * Error esperado de la aplicación: la CLI lo muestra como mensaje amigable (sin traza).
 */
abstract class ApplicationException extends RuntimeException
{
}
