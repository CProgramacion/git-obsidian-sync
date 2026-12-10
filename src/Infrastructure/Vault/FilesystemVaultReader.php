<?php

declare(strict_types=1);

namespace App\Infrastructure\Vault;

use App\Application\Port\VaultReaderInterface;
use App\Domain\Note\ParsedNote;
use App\Infrastructure\Filesystem\LocalFilesystem;
use DateTimeImmutable;

final readonly class FilesystemVaultReader implements VaultReaderInterface
{
    public function __construct(
        private FrontmatterCodec $codec = new FrontmatterCodec(),
        private LocalFilesystem $filesystem = new LocalFilesystem(),
    ) {
    }

    public function exists(string $vault, string $path): bool
    {
        return is_file($this->filesystem->resolve($vault, $path));
    }

    public function readNote(string $vault, string $path): ?ParsedNote
    {
        $absolute = $this->filesystem->resolve($vault, $path);
        if (!is_file($absolute) || !is_readable($absolute)) {
            return null;
        }

        $contents = $this->filesystem->read($absolute);
        $split = $this->codec->split($contents);
        $modified = filemtime($absolute);

        return new ParsedNote(
            $path,
            $split->frontmatter ?? [],
            $split->valid ? $split->body : str_replace("\r\n", "\n", $contents),
            $modified === false ? null : (new DateTimeImmutable())->setTimestamp($modified),
        );
    }

    public function listNotes(string $vault, string $folder): array
    {
        $directory = $this->filesystem->resolve($vault, $folder);
        if (!is_dir($directory)) {
            return [];
        }

        $entries = scandir($directory);
        if ($entries === false) {
            return [];
        }

        $notes = [];
        foreach ($entries as $entry) {
            if (str_starts_with($entry, '.') || !str_ends_with(strtolower($entry), '.md')) {
                continue;
            }

            if (is_file($directory . '/' . $entry)) {
                $notes[] = trim($folder, '/') === '' ? $entry : trim($folder, '/') . '/' . $entry;
            }
        }

        sort($notes);

        return $notes;
    }
}
