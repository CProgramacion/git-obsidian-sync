<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

final readonly class MermaidNode
{
    public function __construct(
        public string $id,
        public string $label,
        public NodeShape $shape,
        public ?string $subgraphId = null,
    ) {
    }
}
