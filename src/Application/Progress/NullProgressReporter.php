<?php

declare(strict_types=1);

namespace App\Application\Progress;

use App\Application\Port\ProgressReporterInterface;

final class NullProgressReporter implements ProgressReporterInterface
{
    public function start(int $total, string $message): void
    {
    }

    public function advance(string $detail = ''): void
    {
    }

    public function finish(): void
    {
    }
}
