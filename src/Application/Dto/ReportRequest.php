<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Application\Config\ProjectContext;

final readonly class ReportRequest
{
    public function __construct(
        public ProjectContext $context,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $author = null,
    ) {
    }
}
