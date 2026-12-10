<?php

declare(strict_types=1);

use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtReport;
use App\Domain\Debt\DebtSeverity;

function debtItem(DebtSeverity $severity, string $path = 'a.php', ?int $line = 1, string $fingerprint = ''): DebtItem
{
    return new DebtItem(
        DebtCategory::PendingMarker,
        $severity,
        $path,
        $line,
        'Mensaje ' . $severity->value,
        'Sugerencia',
        null,
        $fingerprint,
    );
}

describe('DebtItem y DebtReport', function (): void {
    it('el ID es estable aunque cambie la línea', function (): void {
        $a = new DebtItem(
            DebtCategory::LongMethod,
            DebtSeverity::Medium,
            'a.php',
            10,
            '40 líneas',
            'x',
            'A::b',
            'metodo-largo',
        );
        $b = new DebtItem(
            DebtCategory::LongMethod,
            DebtSeverity::High,
            'a.php',
            25,
            '90 líneas',
            'x',
            'A::b',
            'metodo-largo',
        );
        $c = new DebtItem(
            DebtCategory::LongMethod,
            DebtSeverity::Medium,
            'a.php',
            10,
            '40 líneas',
            'x',
            'A::c',
            'metodo-largo',
        );

        expect($a->id())->toBe($b->id())
            ->and($a->id())->not->toBe($c->id())
            ->and($a->blockId())->toMatch('/^debt-[0-9a-f]{8}$/')
            ->and($a->location())->toBe('a.php:10')
            ->and(debtItem(DebtSeverity::Low, 'b.php', null)->location())->toBe('b.php');
    });

    it('ordena por severidad, ruta y línea, y elimina duplicados', function (): void {
        $report = DebtReport::fromItems([
            debtItem(DebtSeverity::Low, 'z.php'),
            debtItem(DebtSeverity::Critical, 'b.php', 5),
            debtItem(DebtSeverity::Critical, 'a.php', 9),
            debtItem(DebtSeverity::Medium),
            debtItem(DebtSeverity::Medium),
        ]);

        $order = array_map(static fn (DebtItem $i): string => $i->severity->value . ':' . $i->path, $report->items());

        expect($order)->toBe(['critica:a.php', 'critica:b.php', 'media:a.php', 'baja:z.php'])
            ->and($report->count())->toBe(4)
            ->and($report->countBySeverity())->toBe(['critica' => 2, 'alta' => 0, 'media' => 1, 'baja' => 1])
            ->and($report->highestSeverity())->toBe(DebtSeverity::Critical)
            ->and($report->hasAtLeast(DebtSeverity::High))->toBeTrue();
    });

    it('filtra, combina y describe informes vacíos', function (): void {
        $report = DebtReport::fromItems([debtItem(DebtSeverity::Low, 'a.php'), debtItem(DebtSeverity::High, 'b.php')]);

        expect($report->forPaths(['a.php'])->count())->toBe(1)
            ->and($report->merge(DebtReport::fromItems([debtItem(DebtSeverity::Medium, 'c.php')]))->count())->toBe(3)
            ->and(DebtReport::empty()->isEmpty())->toBeTrue()
            ->and(DebtReport::empty()->highestSeverity())->toBeNull()
            ->and(DebtReport::empty()->hasAtLeast(DebtSeverity::Low))->toBeFalse()
            ->and(DebtCategory::LayerViolation->label())->toBe('Violación de capas');
    });
});
