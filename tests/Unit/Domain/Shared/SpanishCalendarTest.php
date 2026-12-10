<?php

declare(strict_types=1);

use App\Domain\Shared\SpanishCalendar;

describe('SpanishCalendar', function (): void {
    it('nombra días y meses en español', function (): void {
        $date = new DateTimeImmutable('2026-12-09');

        expect(SpanishCalendar::dayName($date))->toBe('miércoles')
            ->and(SpanishCalendar::monthName($date))->toBe('diciembre')
            ->and(SpanishCalendar::longDate($date))->toBe('miércoles 9 de diciembre de 2026')
            ->and(SpanishCalendar::dayWithName($date))->toBe('miércoles 9 de diciembre');
    });

    it('describe rangos sin repetir mes ni año', function (string $from, string $to, string $label): void {
        expect(SpanishCalendar::rangeLabel(new DateTimeImmutable($from), new DateTimeImmutable($to)))->toBe($label);
    })->with([
        'mismo día' => ['2026-12-07', '2026-12-07', '7 de diciembre de 2026'],
        'mismo mes' => ['2026-12-07', '2026-12-11', '7 al 11 de diciembre de 2026'],
        'mismo año' => ['2026-11-30', '2026-12-04', '30 de noviembre al 4 de diciembre de 2026'],
        'distinto año' => ['2026-12-28', '2027-01-01', '28 de diciembre de 2026 al 1 de enero de 2027'],
    ]);

    it('redacta el periodo de un resumen', function (): void {
        expect(SpanishCalendar::betweenLabel(new DateTimeImmutable('2026-12-07'), new DateTimeImmutable('2026-12-11')))
            ->toBe('el lunes 7 y el viernes 11 de diciembre de 2026');
    });
});
