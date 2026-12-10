<?php

declare(strict_types=1);

namespace App\Domain\Time;

use App\Domain\Shared\InvalidValueException;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Rango de días completos e inclusivo (desde las 00:00:00 del inicio hasta las 23:59:59 del fin).
 */
final readonly class DateRange
{
    private function __construct(
        private DateTimeImmutable $start,
        private DateTimeImmutable $end,
    ) {
    }

    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): self
    {
        $start = $from->setTime(0, 0, 0);
        $end = $to->setTimezone($from->getTimezone())->setTime(23, 59, 59);

        if ($start > $end) {
            throw InvalidValueException::because(sprintf(
                'El rango de fechas no es válido: %s es posterior a %s.',
                $from->format('Y-m-d'),
                $to->format('Y-m-d'),
            ));
        }

        return new self($start, $end);
    }

    public static function fromStrings(string $from, string $to, DateTimeZone $timezone): self
    {
        return self::between(self::parseDay($from, $timezone), self::parseDay($to, $timezone));
    }

    /**
     * Lunes a viernes de la semana ISO que contiene el momento indicado.
     */
    public static function workWeekOf(DateTimeImmutable $moment): self
    {
        $offset = (int) $moment->format('N') - 1;
        $monday = $moment->setTime(0, 0, 0)->sub(new DateInterval(sprintf('P%dD', $offset)));

        return self::between($monday, $monday->add(new DateInterval('P4D')));
    }

    public static function parseDay(string $value, DateTimeZone $timezone): DateTimeImmutable
    {
        $value = trim($value);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        ) {
            throw InvalidValueException::because(sprintf(
                'La fecha "%s" no es válida: usa el formato AAAA-MM-DD.',
                $value,
            ));
        }

        return $date;
    }

    public function start(): DateTimeImmutable
    {
        return $this->start;
    }

    public function end(): DateTimeImmutable
    {
        return $this->end;
    }

    public function timezone(): DateTimeZone
    {
        return $this->start->getTimezone();
    }

    public function contains(DateTimeImmutable $moment): bool
    {
        $local = $moment->setTimezone($this->start->getTimezone());

        return $local >= $this->start && $local <= $this->end;
    }

    /**
     * @return list<DateTimeImmutable>
     */
    public function days(): array
    {
        $days = [];
        $cursor = $this->start;
        $oneDay = new DateInterval('P1D');

        while ($cursor <= $this->end) {
            $days[] = $cursor;
            $cursor = $cursor->add($oneDay);
        }

        return $days;
    }

    public function lengthInDays(): int
    {
        return count($this->days());
    }

    public function equals(self $other): bool
    {
        return $this->start == $other->start && $this->end == $other->end;
    }

    public function label(): string
    {
        return sprintf('%s → %s', $this->start->format('Y-m-d'), $this->end->format('Y-m-d'));
    }
}
