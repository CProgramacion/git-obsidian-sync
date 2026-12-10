<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

final readonly class StructuredNote
{
    public function __construct(
        public string $title,
        public string $body,
    ) {
    }
}
