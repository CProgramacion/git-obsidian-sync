<?php

declare(strict_types=1);

namespace App\Domain\Git;

/**
 * Tipo de cambio de un archivo dentro de un commit (letra de estado de git).
 */
enum ChangeType: string
{
    case Added = 'A';
    case Modified = 'M';
    case Deleted = 'D';
    case Renamed = 'R';
    case Copied = 'C';
    case TypeChanged = 'T';
    case Unmerged = 'U';
    case Unknown = 'X';

    public static function fromStatus(string $status): self
    {
        $letter = strtoupper(substr(trim($status), 0, 1));

        return self::tryFrom($letter) ?? self::Unknown;
    }

    public function label(): string
    {
        return match ($this) {
            self::Added => 'agregado',
            self::Modified => 'modificado',
            self::Deleted => 'eliminado',
            self::Renamed => 'renombrado',
            self::Copied => 'copiado',
            self::TypeChanged => 'tipo cambiado',
            self::Unmerged => 'sin fusionar',
            self::Unknown => 'desconocido',
        };
    }
}
