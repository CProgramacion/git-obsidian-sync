<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use DateTimeInterface;

/**
 * Nombres de días y meses en español sin depender de la extensión intl.
 */
final class SpanishCalendar
{
    private const DAYS = [
        1 => 'lunes',
        2 => 'martes',
        3 => 'miércoles',
        4 => 'jueves',
        5 => 'viernes',
        6 => 'sábado',
        7 => 'domingo',
    ];

    private const MONTHS = [
        1 => 'enero',
        2 => 'febrero',
        3 => 'marzo',
        4 => 'abril',
        5 => 'mayo',
        6 => 'junio',
        7 => 'julio',
        8 => 'agosto',
        9 => 'septiembre',
        10 => 'octubre',
        11 => 'noviembre',
        12 => 'diciembre',
    ];

    private function __construct()
    {
    }

    public static function dayName(DateTimeInterface $date): string
    {
        return self::DAYS[(int) $date->format('N')] ?? '';
    }

    public static function monthName(DateTimeInterface $date): string
    {
        return self::MONTHS[(int) $date->format('n')] ?? '';
    }

    /**
     * "lunes 7 de diciembre de 2026".
     */
    public static function longDate(DateTimeInterface $date): string
    {
        return sprintf('%s %s', self::dayName($date), self::fullDate($date));
    }

    /**
     * "7 de diciembre de 2026".
     */
    public static function fullDate(DateTimeInterface $date): string
    {
        return sprintf('%d de %s de %s', (int) $date->format('j'), self::monthName($date), $date->format('Y'));
    }

    /**
     * "7 de diciembre".
     */
    public static function dayAndMonth(DateTimeInterface $date): string
    {
        return sprintf('%d de %s', (int) $date->format('j'), self::monthName($date));
    }

    /**
     * "lunes 7 de diciembre".
     */
    public static function dayWithName(DateTimeInterface $date): string
    {
        return sprintf('%s %s', self::dayName($date), self::dayAndMonth($date));
    }

    /**
     * "el lunes 7 y el viernes 11 de diciembre de 2026" (sin repetir mes ni año innecesariamente).
     */
    public static function betweenLabel(DateTimeInterface $from, DateTimeInterface $to): string
    {
        $start = match (true) {
            $from->format('Y-m') === $to
                ->format('Y-m') => sprintf('%s %d', self::dayName($from), (int) $from->format('j')),
            $from->format('Y') === $to->format('Y') => self::dayWithName($from),
            default => self::longDate($from),
        };

        return sprintf('el %s y el %s', $start, self::longDate($to));
    }

    /**
     * "7 al 11 de diciembre de 2026", "28 de noviembre al 4 de diciembre de 2026", etc.
     */
    public static function rangeLabel(DateTimeInterface $from, DateTimeInterface $to): string
    {
        if ($from->format('Y-m-d') === $to->format('Y-m-d')) {
            return self::fullDate($from);
        }

        if ($from->format('Y-m') === $to->format('Y-m')) {
            return sprintf('%d al %s', (int) $from->format('j'), self::fullDate($to));
        }

        if ($from->format('Y') === $to->format('Y')) {
            return sprintf('%s al %s', self::dayAndMonth($from), self::fullDate($to));
        }

        return sprintf('%s al %s', self::fullDate($from), self::fullDate($to));
    }
}
