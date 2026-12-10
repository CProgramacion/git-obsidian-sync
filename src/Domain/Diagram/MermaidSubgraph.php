<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

final readonly class MermaidSubgraph
{
    public function __construct(
        public string $id,
        public string $label,
    ) {
    }
}
