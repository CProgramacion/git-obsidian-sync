<?php

declare(strict_types=1);

use App\Application\Exception\VaultAccessException;
use App\Domain\Note\AutoSection;
use App\Domain\Note\NoteDocument;
use App\Domain\Note\WriteOutcome;
use App\Infrastructure\Vault\FilesystemVaultReader;
use App\Infrastructure\Vault\ObsidianMarkdownVaultWriter;
use Tests\Support\TemporaryDirectory;

/**
 * @param array<string, mixed> $frontmatter
 */
function noteDocument(
    string $content,
    array $frontmatter = [],
    string $time = '2026-12-10T10:00:00+00:00',
): NoteDocument {
    return new NoteDocument(
        'Proyectos/demo/Respel.md',
        'Respel',
        ['title' => 'Respel', 'last_sync' => $time, 'tags' => ['modulo']] + $frontmatter,
        [new AutoSection('documentacion', $content)],
        NoteDocument::DEFAULT_MANUAL_TEMPLATE,
        ['last_sync'],
    );
}

describe('ObsidianMarkdownVaultWriter', function (): void {
    it('crea carpetas y notas con frontmatter, título, bloques y sección manual', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            $outcome = (new ObsidianMarkdownVaultWriter())->writeNote($vault, noteDocument('## Resumen'));
            $content = (string) file_get_contents($vault . '/Proyectos/demo/Respel.md');

            expect($outcome)->toBe(WriteOutcome::Created)
                ->and($content)->toBe(implode("\n", [
                    '---',
                    'title: Respel',
                    "last_sync: '2026-12-10T10:00:00+00:00'",
                    'tags:',
                    '  - modulo',
                    '---',
                    '',
                    '# Respel',
                    '',
                    '<!-- AUTO-GENERATED:START -->',
                    '<!-- seccion: documentacion -->',
                    '## Resumen',
                    '<!-- AUTO-GENERATED:END -->',
                    '',
                    '## Notas manuales',
                    '',
                    '> Todo lo que escribas fuera de los bloques AUTO-GENERATED se conserva en cada sincronización.',
                    '',
                ]));
        } finally {
            TemporaryDirectory::remove($vault);
        }
    });

    it('es idempotente: no reescribe si solo cambiaría la clave volátil', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            $writer = new ObsidianMarkdownVaultWriter();
            $writer->writeNote($vault, noteDocument('## Resumen'));
            $before = (string) file_get_contents($vault . '/Proyectos/demo/Respel.md');

            $again = $writer->writeNote($vault, noteDocument('## Resumen', [], '2026-12-11T09:00:00+00:00'));

            expect($again)->toBe(WriteOutcome::Unchanged)
                ->and((string) file_get_contents($vault . '/Proyectos/demo/Respel.md'))->toBe($before);

            $changed = $writer->writeNote($vault, noteDocument('## Resumen nuevo', [], '2026-12-11T09:00:00+00:00'));

            expect($changed)->toBe(WriteOutcome::Updated)
                ->and((string) file_get_contents($vault . '/Proyectos/demo/Respel.md'))
                ->toContain("last_sync: '2026-12-11T09:00:00+00:00'");
        } finally {
            TemporaryDirectory::remove($vault);
        }
    });

    it('respeta notas manuales, claves y etiquetas añadidas por el usuario y finales CRLF', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            $writer = new ObsidianMarkdownVaultWriter();
            $path = $vault . '/Proyectos/demo/Respel.md';
            $writer->writeNote($vault, noteDocument('## Viejo'));

            $edited = str_replace(
                ['tags:', '## Notas manuales'],
                ["prioridad: alta\ntags:\n  - importante", "Párrafo manual arriba.\n\n## Notas manuales"],
                (string) file_get_contents($path),
            ) . "\nApuntes del equipo.\n";
            file_put_contents($path, str_replace("\n", "\r\n", $edited));

            $outcome = $writer->writeNote($vault, noteDocument('## Nuevo'));
            $content = (string) file_get_contents($path);
            $note = (new FilesystemVaultReader())->readNote($vault, 'Proyectos/demo/Respel.md');

            expect($outcome)->toBe(WriteOutcome::Updated)
                ->and($content)->toContain('## Nuevo')
                ->and($content)->not->toContain('## Viejo')
                ->and($content)->toContain('Párrafo manual arriba.')
                ->and($content)->toContain('Apuntes del equipo.')
                ->and($note?->frontmatter['prioridad'])->toBe('alta')
                ->and($note?->frontmatter['tags'])->toBe(['modulo', 'importante']);
        } finally {
            TemporaryDirectory::remove($vault);
        }
    });

    it('no toca notas con marcadores rotos o YAML inválido', function (string $existing): void {
        $vault = TemporaryDirectory::create();
        try {
            mkdir($vault . '/Proyectos/demo', 0775, true);
            file_put_contents($vault . '/Proyectos/demo/Respel.md', $existing);

            expect(
                (new ObsidianMarkdownVaultWriter())->writeNote($vault, noteDocument('x')),
            )->toBe(WriteOutcome::Conflict)
                ->and((string) file_get_contents($vault . '/Proyectos/demo/Respel.md'))->toBe($existing);
        } finally {
            TemporaryDirectory::remove($vault);
        }
    })->with([
        'marcador sin cierre' => ["# Respel\n<!-- AUTO-GENERATED:START -->\nmanual valioso\n"],
        'yaml inválido' => ["---\ntitle: [roto\n---\n# Respel\n"],
    ]);

    it('crea notas con nombre único, mueve archivos y prepara carpetas', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            $writer = new ObsidianMarkdownVaultWriter();

            $first = $writer->createNote($vault, 'Notas/Idea.md', ['title' => 'Idea', 'nada' => null], "# Idea\n");
            $second = $writer->createNote($vault, 'Notas/Idea.md', [], "# Idea\n");
            file_put_contents($vault . '/borrador.md', 'x');
            $moved = $writer->moveNote($vault, 'borrador.md', 'archivo/borrador.md');

            expect($first)->toBe('Notas/Idea.md')
                ->and($second)->toBe('Notas/Idea (2).md')
                ->and((string) file_get_contents($vault . '/Notas/Idea.md'))->toBe("---\ntitle: Idea\n---\n\n# Idea\n")
                ->and($moved)->toBe('archivo/borrador.md')
                ->and(is_file($vault . '/borrador.md'))->toBeFalse()
                ->and($writer->ensureFolder($vault, 'Nueva/Sub'))->toBeTrue()
                ->and($writer->ensureFolder($vault, 'Nueva/Sub'))->toBeFalse();
        } finally {
            TemporaryDirectory::remove($vault);
        }
    });

    it('impide escribir fuera de la bóveda', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            (new ObsidianMarkdownVaultWriter())->createNote($vault, '../fuera.md', [], 'x');
        } finally {
            TemporaryDirectory::remove($vault);
        }
    })->throws(VaultAccessException::class);
});
