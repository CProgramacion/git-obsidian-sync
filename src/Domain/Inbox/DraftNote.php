<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

use DateTimeImmutable;

/**
 * Nota cruda pendiente de procesar en la bandeja de entrada (Borradores/ o Inbox/).
 */
final readonly class DraftNote
{
    /**
     * @param array<string, mixed> $frontmatter
     */
    public function __construct(
        public string $path,
        public string $body,
        public array $frontmatter = [],
        public ?DateTimeImmutable $modifiedAt = null,
    ) {
    }

    public function fileName(): string
    {
        $parts = explode('/', str_replace('\\', '/', $this->path));

        return (string) end($parts);
    }

    public function stem(): string
    {
        return preg_replace('/\.md$/i', '', $this->fileName()) ?? $this->fileName();
    }
}
