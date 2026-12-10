<?php

declare(strict_types=1);

namespace App\Domain\Note;

use App\Domain\Shared\InvalidValueException;

/**
 * Bloque de contenido generado automáticamente, delimitado en la nota por
 * <!-- AUTO-GENERATED:START --> y <!-- AUTO-GENERATED:END -->.
 */
final readonly class AutoSection
{
    public string $content;

    public function __construct(public string $key, string $content)
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $key) !== 1) {
            throw InvalidValueException::because(sprintf(
                'La clave de sección "%s" solo admite minúsculas, números y guiones.',
                $key,
            ));
        }

        if (str_contains($content, '<!-- AUTO-GENERATED:')) {
            throw InvalidValueException::because(
                'El contenido de una sección no puede contener marcadores AUTO-GENERATED.',
            );
        }

        $this->content = trim($content);
    }
}
