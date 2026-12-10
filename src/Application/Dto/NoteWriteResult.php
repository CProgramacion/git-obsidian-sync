<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Note\WriteOutcome;

final readonly class NoteWriteResult
{
    public function __construct(
        public string $path,
        public WriteOutcome $outcome,
        public string $label,
    ) {
    }
}
