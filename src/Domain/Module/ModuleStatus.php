<?php

declare(strict_types=1);

namespace App\Domain\Module;

use DateTimeImmutable;

/**
 * Estado de actividad de un módulo según la fecha de su último commit.
 */
enum ModuleStatus: string
{
    case Active = 'activo';
    case Stable = 'estable';
    case Inactive = 'inactivo';

    public const ACTIVE_DAYS = 30;
    public const STABLE_DAYS = 180;

    public static function fromLastActivity(?DateTimeImmutable $lastActivity, DateTimeImmutable $now): self
    {
        if ($lastActivity === null) {
            return self::Inactive;
        }

        $days = (int) floor(($now->getTimestamp() - $lastActivity->getTimestamp()) / 86400);

        return match (true) {
            $days <= self::ACTIVE_DAYS => self::Active,
            $days <= self::STABLE_DAYS => self::Stable,
            default => self::Inactive,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo (cambios en los últimos 30 días)',
            self::Stable => 'Estable (sin cambios recientes)',
            self::Inactive => 'Inactivo (más de 6 meses sin cambios)',
        };
    }
}
