<?php

declare(strict_types=1);

namespace Tests\Support;

final readonly class CliResult
{
    public function __construct(
        public int $exitCode,
        public string $output,
        public string $errorOutput,
    ) {
    }

    public function display(): string
    {
        return $this->output . $this->errorOutput;
    }
}
