<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

use App\Domain\Concept\Concept;
use App\Domain\Concept\WikiLinker;
use App\Domain\Note\NotePath;
use App\Domain\Shared\Text;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Servicio de dominio que convierte una nota cruda en una nota estructurada de Obsidian:
 * limpieza, título y jerarquía de encabezados, diagramas Mermaid de los flujos detectados,
 * [[WikiLinks]] a conceptos técnicos y frontmatter YAML.
 */
final readonly class DraftNoteFormatter
{
    public const PROCESSED_TAG = 'nota-procesada';

    private WikiLinker $linker;

    public function __construct(
        private MarkdownCleaner $cleaner = new MarkdownCleaner(),
        private HeadingStructurer $structurer = new HeadingStructurer(),
        private FlowDetector $flowDetector = new FlowDetector(),
        ?WikiLinker $linker = null,
    ) {
        $this->linker = $linker ?? WikiLinker::withDefaultCatalog();
    }

    public function format(DraftNote $draft, DateTimeImmutable $now): FormattedNote
    {
        $clean = $this->cleaner->clean($draft->body);
        $structured = $this->structurer->structure($clean, $this->fallbackTitle($draft));

        $declaredTitle = $draft->frontmatter['title'] ?? null;
        $title = Text::ucfirst(
            is_string($declaredTitle) && trim($declaredTitle) !== '' ? trim($declaredTitle) : $structured->title,
        );

        $flows = $this->flowDetector->detect($structured->body);
        $body = $this->insertDiagrams($structured->body, $flows);
        $linked = $this->linker->link($body);

        $content = '# ' . $title . "\n";
        if (trim($linked->text) !== '') {
            $content = $this->cleaner->clean($content . "\n" . $linked->text);
        }

        return new FormattedNote(
            $title,
            NotePath::sanitizeSegment($title) . '.md',
            $this->frontmatter($draft, $title, $linked->concepts, $now),
            $content,
            array_map(static fn (Concept $concept): string => $concept->name, $linked->concepts),
            count($flows),
        );
    }

    /**
     * @param list<DetectedFlow> $flows
     */
    private function insertDiagrams(string $body, array $flows): string
    {
        if ($flows === []) {
            return $body;
        }

        $lines = explode("\n", rtrim($body, "\n"));
        foreach (array_reverse($flows) as $flow) {
            $diagram = [
                '',
                '_Diagrama conceptual generado a partir del flujo anterior:_',
                '',
                ...explode("\n", $flow->toDiagram()->toMarkdown()),
                '',
            ];
            array_splice($lines, $flow->lastLine + 1, 0, $diagram);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<Concept> $concepts
     * @return array<string, mixed>
     */
    private function frontmatter(DraftNote $draft, string $title, array $concepts, DateTimeImmutable $now): array
    {
        $existing = $draft->frontmatter;
        $tags = $this->normalizeTags($existing['tags'] ?? []);
        foreach ($concepts as $concept) {
            $tags[] = $concept->tag;
        }
        $tags[] = self::PROCESSED_TAG;

        $created = $existing['created'] ?? $existing['date'] ?? null;
        if (!is_string($created) || trim($created) === '') {
            $created = ($draft->modifiedAt ?? $now)->format('Y-m-d');
        }

        $managed = [
            'title' => $title,
            'created' => $created,
            'processed_at' => $now->format(DateTimeInterface::ATOM),
            'source' => $draft->path,
            'status' => 'procesada',
            'type' => 'nota',
            'tags' => array_values(array_unique($tags)),
        ];

        return $managed + $existing;
    }

    /**
     * @return list<string>
     */
    private function normalizeTags(mixed $tags): array
    {
        if (is_string($tags)) {
            $tags = preg_split('/[\s,]+/u', $tags) ?: [];
        }

        if (!is_array($tags)) {
            return [];
        }

        $normalized = [];
        foreach ($tags as $tag) {
            if (!is_string($tag)) {
                continue;
            }

            $tag = trim(ltrim(trim($tag), '#'));
            if ($tag !== '') {
                $normalized[] = $tag;
            }
        }

        return $normalized;
    }

    private function fallbackTitle(DraftNote $draft): string
    {
        $title = trim(str_replace(['_', '-'], ' ', $draft->stem()));

        return $title === '' ? 'Nota sin título' : Text::ucfirst($title);
    }
}
