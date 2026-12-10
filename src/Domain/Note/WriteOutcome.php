<?php

declare(strict_types=1);

namespace App\Domain\Note;

enum WriteOutcome: string
{
    case Created = 'creada';
    case Updated = 'actualizada';
    case Unchanged = 'sin-cambios';
    case Conflict = 'conflicto';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'creada',
            self::Updated => 'actualizada',
            self::Unchanged => 'sin cambios',
            self::Conflict => 'conflicto (no modificada)',
        };
    }

    public function changed(): bool
    {
        return $this === self::Created || $this === self::Updated;
    }
}
