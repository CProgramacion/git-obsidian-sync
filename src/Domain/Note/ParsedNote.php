<?php

declare(strict_types=1);

namespace App\Domain\Note;

use DateTimeImmutable;

/**
 * Nota leída de la bóveda: frontmatter ya interpretado y cuerpo Markdown.
 */
final readonly class ParsedNote
{
    /**
     * @param array<string, mixed> $frontmatter
     */
    public function __construct(
        public string $path,
        public array $frontmatter,
        public string $body,
        public ?DateTimeImmutable $modifiedAt = null,
    ) {
    }
}
