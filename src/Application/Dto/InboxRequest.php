<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Application\Config\ProjectContext;

final readonly class InboxRequest
{
    public function __construct(
        public ProjectContext $context,
        public bool $dryRun = false,
    ) {
    }
}
