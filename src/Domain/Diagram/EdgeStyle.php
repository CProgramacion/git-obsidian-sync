<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

enum EdgeStyle
{
    case Solid;
    case Dotted;
    case Thick;

    public function arrow(): string
    {
        return match ($this) {
            self::Solid => '-->',
            self::Dotted => '-.->',
            self::Thick => '==>',
        };
    }
}
