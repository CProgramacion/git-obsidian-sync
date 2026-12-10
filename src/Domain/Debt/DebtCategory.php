<?php

declare(strict_types=1);

namespace App\Domain\Debt;

enum DebtCategory: string
{
    case MissingTest = 'sin-test';
    case LongMethod = 'metodo-largo';
    case HighComplexity = 'complejidad-alta';
    case PendingMarker = 'comentario-pendiente';
    case LayerViolation = 'violacion-de-capas';

    public function label(): string
    {
        return match ($this) {
            self::MissingTest => 'Sin test',
            self::LongMethod => 'Método largo',
            self::HighComplexity => 'Complejidad alta',
            self::PendingMarker => 'Comentario pendiente',
            self::LayerViolation => 'Violación de capas',
        };
    }
}
