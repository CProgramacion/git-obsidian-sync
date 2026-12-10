<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

final readonly class FormattedNote
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param list<string> $concepts nombres de los conceptos enlazados
     */
    public function __construct(
        public string $title,
        public string $fileName,
        public array $frontmatter,
        public string $body,
        public array $concepts,
        public int $diagrams,
    ) {
    }
}
