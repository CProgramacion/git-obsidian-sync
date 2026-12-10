<?php

declare(strict_types=1);

namespace App\Infrastructure\Vault;

use App\Application\Port\VaultWriterInterface;
use App\Domain\Note\NoteDocument;
use App\Domain\Note\WriteOutcome;
use App\Infrastructure\Filesystem\LocalFilesystem;

/**
 * Escritor idempotente de notas de Obsidian.
 *
 * - Crea las carpetas que falten.
 * - En notas existentes solo reemplaza los bloques AUTO-GENERATED indicados y las claves de
 *   frontmatter gestionadas; las notas manuales y las claves añadidas por el usuario se respetan.
 * - Si nada cambió (ignorando claves volátiles como last_sync) no reescribe el archivo.
 * - Si los marcadores están rotos o el YAML es inválido devuelve Conflict y no toca la nota.
 */
final readonly class ObsidianMarkdownVaultWriter implements VaultWriterInterface
{
    public function __construct(
        private FrontmatterCodec $codec = new FrontmatterCodec(),
        private AutoSectionMerger $merger = new AutoSectionMerger(),
        private LocalFilesystem $filesystem = new LocalFilesystem(),
    ) {
    }

    public function writeNote(string $vault, NoteDocument $note): WriteOutcome
    {
        $path = $this->filesystem->resolve($vault, $note->path);

        if (!is_file($path)) {
            $this->filesystem->write($path, $this->renderNew($note));

            return WriteOutcome::Created;
        }

        $current = $this->filesystem->read($path);
        $split = $this->codec->split($current);
        if (!$split->valid) {
            return WriteOutcome::Conflict;
        }

        try {
            $body = $this->merger->merge($split->body, $note->sections);
        } catch (MalformedNoteException) {
            return WriteOutcome::Conflict;
        }

        $existing = $split->frontmatter ?? [];
        $stable = $this->compose($this->mergeFrontmatter($existing, $note, true), $body, $split->frontmatter === null);

        if ($this->normalize($stable) === $this->normalize($current)) {
            return WriteOutcome::Unchanged;
        }

        $this->filesystem->write(
            $path,
            $this->compose($this->mergeFrontmatter($existing, $note, false), $body, $split->frontmatter === null),
        );

        return WriteOutcome::Updated;
    }

    public function createNote(string $vault, string $path, array $frontmatter, string $body): string
    {
        $target = $this->filesystem->uniquePath($this->filesystem->resolve($vault, $path));
        $this->filesystem
            ->write($target, $this->codec->render($this->withoutNulls($frontmatter)) . "\n" . ltrim($body));

        return $this->filesystem->relative($vault, $target);
    }

    public function moveNote(string $vault, string $from, string $to): string
    {
        $source = $this->filesystem->resolve($vault, $from);
        $target = $this->filesystem->uniquePath($this->filesystem->resolve($vault, $to));
        $this->filesystem->move($source, $target);

        return $this->filesystem->relative($vault, $target);
    }

    public function ensureFolder(string $vault, string $folder): bool
    {
        return $this->filesystem->ensureDirectory($this->filesystem->resolve($vault, $folder));
    }

    private function renderNew(NoteDocument $note): string
    {
        $blocks = implode("\n\n", array_map(fn ($section): string => $this->merger->render($section), $note->sections));
        $content = $this->codec->render($this->withoutNulls($note->frontmatter)) . "\n# " . $note->title . "\n";

        if ($blocks !== '') {
            $content .= "\n" . $blocks . "\n";
        }

        if (trim($note->manualTemplate) !== '') {
            $content .= "\n" . rtrim($note->manualTemplate) . "\n";
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $existing
     * @return array<string, mixed>
     */
    private function mergeFrontmatter(array $existing, NoteDocument $note, bool $keepExistingVolatile): array
    {
        $result = $existing;

        foreach ($note->frontmatter as $key => $value) {
            if ($value === null) {
                continue;
            }

            if (
                $keepExistingVolatile
                && in_array($key, $note->volatileKeys, true)
                && array_key_exists($key, $existing)
            ) {
                continue;
            }

            if (in_array($key, $note->mergeableKeys, true) && is_array($value)) {
                $result[$key] = $this->mergeList($value, $existing[$key] ?? []);
                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param array<mixed> $managed
     * @return list<mixed>
     */
    private function mergeList(array $managed, mixed $current): array
    {
        $values = array_values($managed);
        $extra = is_array($current) ? $current : (is_string($current) && $current !== '' ? [$current] : []);

        foreach ($extra as $item) {
            if (!in_array($item, $values, true)) {
                $values[] = $item;
            }
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    private function compose(array $frontmatter, string $body, bool $hadNoFrontmatter): string
    {
        $rendered = $this->codec->render($frontmatter);

        if ($hadNoFrontmatter && $rendered !== '') {
            return $rendered . "\n" . ltrim($body, "\n");
        }

        return $rendered . $body;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function withoutNulls(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null);
    }

    private function normalize(string $content): string
    {
        $content = str_replace("\r\n", "\n", $content);
        if (str_starts_with($content, "\u{FEFF}")) {
            $content = substr($content, 3);
        }

        return rtrim($content) . "\n";
    }
}
