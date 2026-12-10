<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Note\WriteOutcome;

final readonly class ModuleSyncResult
{
    /**
     * @param list<string> $concepts
     */
    public function __construct(
        public string $module,
        public string $notePath,
        public WriteOutcome $outcome,
        public int $commits,
        public int $files,
        public int $diagramNodes,
        public int $diagramEdges,
        public array $concepts,
    ) {
    }
}
