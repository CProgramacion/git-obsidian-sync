<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Application\Config\ProjectContext;

final readonly class SyncRequest
{
    public function __construct(
        public ProjectContext $context,
        public ?string $since = null,
        public ?string $branch = null,
        public ?string $module = null,
    ) {
    }
}
