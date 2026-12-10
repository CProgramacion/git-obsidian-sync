<?php

declare(strict_types=1);

namespace App\Infrastructure\Vault;

final readonly class FrontmatterSplit
{
    /**
     * @param array<string, mixed>|null $frontmatter null si la nota no tiene frontmatter
     */
    public function __construct(
        public ?array $frontmatter,
        public string $body,
        public bool $valid = true,
    ) {
    }
}
