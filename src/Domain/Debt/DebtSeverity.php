<?php

declare(strict_types=1);

namespace App\Domain\Debt;

use App\Domain\Shared\InvalidValueException;
use App\Domain\Shared\Text;

/**
 * Value Object (enum inmutable) con la severidad de un hallazgo de deuda técnica.
 */
enum DebtSeverity: string
{
    case Critical = 'critica';
    case High = 'alta';
    case Medium = 'media';
    case Low = 'baja';

    public static function fromString(string $value): self
    {
        $normalized = mb_strtolower(Text::stripAccents(trim($value)));

        return match ($normalized) {
            'critica', 'critical', 'blocker' => self::Critical,
            'alta', 'high', 'major' => self::High,
            'media', 'medium', 'moderate' => self::Medium,
            'baja', 'low', 'minor', 'info' => self::Low,
            default => throw InvalidValueException::because(sprintf(
                'Severidad "%s" desconocida. Valores válidos: critica, alta, media, baja.',
                $value,
            )),
        };
    }

    /**
     * @return list<self> de mayor a menor severidad
     */
    public static function ordered(): array
    {
        return [self::Critical, self::High, self::Medium, self::Low];
    }

    public function weight(): int
    {
        return match ($this) {
            self::Critical => 4,
            self::High => 3,
            self::Medium => 2,
            self::Low => 1,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Crítica',
            self::High => 'Alta',
            self::Medium => 'Media',
            self::Low => 'Baja',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Critical => '🔴',
            self::High => '🟠',
            self::Medium => '🟡',
            self::Low => '🔵',
        };
    }

    public function isAtLeast(self $other): bool
    {
        return $this->weight() >= $other->weight();
    }

    public function compareTo(self $other): int
    {
        return $this->weight() <=> $other->weight();
    }
}
