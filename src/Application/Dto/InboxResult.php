<?php

declare(strict_types=1);

namespace App\Application\Dto;

final readonly class InboxResult
{
    /**
     * @param list<InboxItemResult> $items
     * @param list<string> $scannedFolders
     */
    public function __construct(
        public array $items,
        public array $scannedFolders,
    ) {
    }

    public function processedCount(): int
    {
        return count(array_filter(
            $this->items,
            static fn (InboxItemResult $item): bool => $item->status === InboxItemResult::PROCESSED,
        ));
    }
}
