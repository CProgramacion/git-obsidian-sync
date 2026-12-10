<?php

declare(strict_types=1);

namespace App\Application\Dto;

final readonly class InboxItemResult
{
    public const PROCESSED = 'procesada';
    public const PREVIEW = 'vista previa';
    public const SKIPPED = 'omitida';

    /**
     * @param list<string> $concepts
     */
    public function __construct(
        public string $source,
        public string $status,
        public ?string $target = null,
        public ?string $title = null,
        public array $concepts = [],
        public int $diagrams = 0,
        public ?string $archivedAs = null,
        public ?string $reason = null,
    ) {
    }
}
