<?php

declare(strict_types=1);

use App\Domain\Debt\DebtSeverity;
use App\Domain\Shared\InvalidValueException;

describe('DebtSeverity', function (): void {
    it('ordena de crítica a baja con pesos decrecientes', function (): void {
        $weights = array_map(static fn (DebtSeverity $s): int => $s->weight(), DebtSeverity::ordered());

        expect(DebtSeverity::ordered())->toBe(
            [DebtSeverity::Critical, DebtSeverity::High, DebtSeverity::Medium, DebtSeverity::Low],
        )
            ->and($weights)->toBe([4, 3, 2, 1])
            ->and(DebtSeverity::High->isAtLeast(DebtSeverity::Medium))->toBeTrue()
            ->and(DebtSeverity::Low->isAtLeast(DebtSeverity::Medium))->toBeFalse()
            ->and(DebtSeverity::Critical->compareTo(DebtSeverity::Low))->toBe(1);
    });

    it('se crea desde texto en español o inglés, con o sin tilde', function (
        string $raw,
        DebtSeverity $expected,
    ): void {
        expect(DebtSeverity::fromString($raw))->toBe($expected);
    })->with([
        ['crítica', DebtSeverity::Critical],
        ['CRITICA', DebtSeverity::Critical],
        ['high', DebtSeverity::High],
        [' media ', DebtSeverity::Medium],
        ['minor', DebtSeverity::Low],
    ]);

    it('rechaza severidades desconocidas', function (): void {
        DebtSeverity::fromString('urgente');
    })->throws(InvalidValueException::class);

    it('tiene etiqueta e icono para Obsidian', function (): void {
        expect(DebtSeverity::Critical->label())->toBe('Crítica')
            ->and(DebtSeverity::Critical->icon())->toBe('🔴')
            ->and(DebtSeverity::Low->icon())->toBe('🔵');
    });
});
