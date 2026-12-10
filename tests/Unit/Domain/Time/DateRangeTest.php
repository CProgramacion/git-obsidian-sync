<?php

declare(strict_types=1);

use App\Domain\Shared\InvalidValueException;
use App\Domain\Time\DateRange;

describe('DateRange', function (): void {
    it('calcula la semana laboral (lunes a viernes) de cualquier día', function (string $day): void {
        $range = DateRange::workWeekOf(new DateTimeImmutable($day . ' 15:30', new DateTimeZone('UTC')));

        expect($range->start()->format('Y-m-d H:i:s'))->toBe('2026-12-07 00:00:00')
            ->and($range->end()->format('Y-m-d H:i:s'))->toBe('2026-12-11 23:59:59')
            ->and($range->lengthInDays())->toBe(5);
    })->with(['2026-12-07', '2026-12-09', '2026-12-11', '2026-12-13']);

    it('incluye los extremos y excluye lo de fuera', function (): void {
        $range = DateRange::fromStrings('2026-12-07', '2026-12-08', new DateTimeZone('UTC'));

        expect($range->contains(new DateTimeImmutable('2026-12-07 00:00:00+00:00')))->toBeTrue()
            ->and($range->contains(new DateTimeImmutable('2026-12-08 23:59:59+00:00')))->toBeTrue()
            ->and($range->contains(new DateTimeImmutable('2026-12-09 00:00:00+00:00')))->toBeFalse()
            ->and($range->contains(new DateTimeImmutable('2026-12-06 23:59:59+00:00')))->toBeFalse();
    });

    it('compara momentos en su propia zona horaria', function (): void {
        $range = DateRange::fromStrings('2026-12-07', '2026-12-07', new DateTimeZone('America/Bogota'));

        expect($range->contains(new DateTimeImmutable('2026-12-08 03:00:00+00:00')))->toBeTrue()
            ->and($range->contains(new DateTimeImmutable('2026-12-08 06:00:00+00:00')))->toBeFalse();
    });

    it('enumera los días del rango', function (): void {
        $days = DateRange::fromStrings('2026-12-30', '2027-01-02', new DateTimeZone('UTC'))->days();

        expect(array_map(static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $days))
            ->toBe(['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02']);
    });

    it('rechaza rangos invertidos y fechas mal formadas', function (string $from, string $to): void {
        DateRange::fromStrings($from, $to, new DateTimeZone('UTC'));
    })->with([
        'invertido' => ['2026-12-10', '2026-12-01'],
        'formato' => ['10/12/2026', '2026-12-11'],
        'fecha imposible' => ['2026-02-30', '2026-03-01'],
    ])->throws(InvalidValueException::class);

    it('es un value object comparable', function (): void {
        $a = DateRange::fromStrings('2026-12-07', '2026-12-11', new DateTimeZone('UTC'));
        $b = DateRange::workWeekOf(new DateTimeImmutable('2026-12-10', new DateTimeZone('UTC')));

        expect($a->equals($b))->toBeTrue()
            ->and($a->label())->toBe('2026-12-07 → 2026-12-11');
    });
});
