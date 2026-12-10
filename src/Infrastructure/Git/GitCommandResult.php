<?php

declare(strict_types=1);

namespace App\Infrastructure\Git;

final readonly class GitCommandResult
{
    public function __construct(
        public bool $successful,
        public string $output,
        public string $errorOutput,
    ) {
    }
}
