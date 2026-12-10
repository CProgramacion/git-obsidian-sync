<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Port\VaultReaderInterface;
use App\Application\Port\VaultWriterInterface;
use App\Domain\Note\NoteDocument;
use App\Domain\Note\ParsedNote;
use App\Domain\Note\WriteOutcome;

/**
 * Bóveda en memoria: registra los documentos escritos y permite sembrar notas existentes.
 */
final class InMemoryVault implements VaultWriterInterface, VaultReaderInterface
{
    /** @var array<string, NoteDocument> */
    public array $documents = [];

    /** @var array<string, array{frontmatter: array<string, mixed>, body: string}> */
    public array $notes = [];

    /** @var list<string> */
    public array $folders = [];

    /** @var array<string, string> origen => destino */
    public array $moves = [];

    /**
     * @param array<string, mixed> $frontmatter
     */
    public function seed(string $path, string $body, array $frontmatter = []): self
    {
        $this->notes[$path] = ['frontmatter' => $frontmatter, 'body' => $body];

        return $this;
    }

    public function writeNote(string $vault, NoteDocument $note): WriteOutcome
    {
        $existed = isset($this->documents[$note->path]) || isset($this->notes[$note->path]);
        $this->documents[$note->path] = $note;

        return $existed ? WriteOutcome::Updated : WriteOutcome::Created;
    }

    public function createNote(string $vault, string $path, array $frontmatter, string $body): string
    {
        $this->notes[$path] = ['frontmatter' => $frontmatter, 'body' => $body];

        return $path;
    }

    public function moveNote(string $vault, string $from, string $to): string
    {
        $this->notes[$to] = $this->notes[$from] ?? ['frontmatter' => [], 'body' => ''];
        unset($this->notes[$from]);
        $this->moves[$from] = $to;

        return $to;
    }

    public function ensureFolder(string $vault, string $folder): bool
    {
        if (in_array($folder, $this->folders, true)) {
            return false;
        }

        $this->folders[] = $folder;

        return true;
    }

    public function exists(string $vault, string $path): bool
    {
        return isset($this->notes[$path]) || isset($this->documents[$path]);
    }

    public function readNote(string $vault, string $path): ?ParsedNote
    {
        if (!isset($this->notes[$path])) {
            return null;
        }

        return new ParsedNote($path, $this->notes[$path]['frontmatter'], $this->notes[$path]['body']);
    }

    public function listNotes(string $vault, string $folder): array
    {
        $prefix = trim($folder, '/') . '/';
        $notes = array_values(array_filter(
            array_map('strval', array_keys($this->notes)),
            static fn (string $path): bool => str_starts_with(
                $path,
                $prefix,
            ) && !str_contains(substr($path, strlen($prefix)), '/'),
        ));
        sort($notes);

        return $notes;
    }
}
