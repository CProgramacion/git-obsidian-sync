<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Port\ClockInterface;
use DateTimeImmutable;

final class FixedClock implements ClockInterface
{
    public function __construct(private readonly DateTimeImmutable $now)
    {
    }

    public static function at(string $moment): self
    {
        return new self(new DateTimeImmutable($moment));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
