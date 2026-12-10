<?php

declare(strict_types=1);

namespace App\Domain\Code;

final readonly class CodeMarker
{
    public function __construct(
        public MarkerType $type,
        public int $line,
        public string $text,
    ) {
    }
}
