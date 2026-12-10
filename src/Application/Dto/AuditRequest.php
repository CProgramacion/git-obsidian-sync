<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Application\Config\ProjectContext;

final readonly class AuditRequest
{
    public function __construct(
        public ProjectContext $context,
        public ?string $module = null,
        public ?string $since = null,
        public bool $allFiles = false,
    ) {
    }
}
