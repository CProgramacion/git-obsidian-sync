<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

final readonly class MermaidEdge
{
    public function __construct(
        public string $from,
        public string $to,
        public ?string $label = null,
        public EdgeStyle $style = EdgeStyle::Solid,
    ) {
    }

    public function sameAs(self $other): bool
    {
        return $this->from === $other->from
            && $this->to === $other->to
            && $this->label === $other->label
            && $this->style === $other->style;
    }
}
