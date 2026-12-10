<?php

declare(strict_types=1);

namespace App\Domain\Concept;

final readonly class LinkedText
{
    /**
     * @param list<Concept> $concepts conceptos enlazados, en orden de aparición
     */
    public function __construct(
        public string $text,
        public array $concepts,
    ) {
    }
}
