<?php

declare(strict_types=1);

namespace App\Domain\Git;

use App\Domain\Shared\InvalidValueException;

/**
 * Archivo afectado por un commit, con estadísticas opcionales de líneas.
 */
final readonly class FileChange
{
    public string $path;

    public function __construct(
        string $path,
        public ChangeType $type,
        public ?int $additions = null,
        public ?int $deletions = null,
    ) {
        $normalized = self::normalizePath($path);

        if ($normalized === '') {
            throw InvalidValueException::because('La ruta de un archivo modificado no puede estar vacía.');
        }

        $this->path = $normalized;
    }

    public static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));

        while (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }

        return ltrim($path, '/');
    }

    public function withStats(?int $additions, ?int $deletions): self
    {
        return new self($this->path, $this->type, $additions, $deletions);
    }

    public function isDeletion(): bool
    {
        return $this->type === ChangeType::Deleted;
    }
}
