<?php

declare(strict_types=1);

use App\Domain\Note\AutoSection;
use App\Domain\Note\ChecklistState;
use App\Domain\Note\NoteDocument;
use App\Domain\Note\NotePath;
use App\Domain\Note\WriteOutcome;
use App\Domain\Shared\InvalidValueException;

describe('NotePath', function (): void {
    it('une segmentos y limpia nombres de archivo para Obsidian', function (): void {
        expect(NotePath::join('Proyectos/', '/mi-app', 'Respel.md'))->toBe('Proyectos/mi-app/Respel.md')
            ->and(NotePath::sanitizeSegment('Plan: v2 [borrador] #1?'))->toBe('Plan v2 borrador 1')
            ->and(NotePath::sanitizeSegment('  ...  '))->toBe('Sin título');
    });

    it('rechaza rutas absolutas o con ..', function (string $path): void {
        NotePath::assertSafe($path);
    })->with(['/etc/passwd', 'C:\\Windows\\x.md', 'notas/../../secreto.md', ''])->throws(InvalidValueException::class);
});

describe('AutoSection y NoteDocument', function (): void {
    it('valida claves y no admite marcadores anidados', function (callable $factory): void {
        $factory();
    })->with([
        'clave con mayúsculas' => [fn () => new AutoSection('Resumen', 'x')],
        'marcador anidado' => [fn () => new AutoSection('a', '<!-- AUTO-GENERATED:START -->')],
        'sin .md' => [fn () => new NoteDocument('a/b.txt', 'T', [], [])],
        'sin título' => [fn () => new NoteDocument('a/b.md', ' ', [], [])],
        'claves repetidas' => [
            fn () => new NoteDocument('a.md', 'T', [], [new AutoSection('a', 'x'), new AutoSection('a', 'y')]),
        ],
    ])->throws(InvalidValueException::class);

    it('recorta el contenido y localiza secciones', function (): void {
        $note = new NoteDocument(
            'a.md',
            'Título',
            ['title' => 'Título'],
            [new AutoSection('resumen', "\n\n## Hola\n\n")],
        );

        expect($note->section('resumen')?->content)->toBe('## Hola')
            ->and($note->section('otra'))->toBeNull()
            ->and($note->mergeableKeys)->toBe(['tags', 'aliases'])
            ->and(WriteOutcome::Unchanged->changed())->toBeFalse()
            ->and(WriteOutcome::Conflict->label())->toContain('conflicto');
    });
});

describe('ChecklistState', function (): void {
    it('lee las tareas marcadas por su ID de bloque', function (): void {
        $markdown = implode("\n", [
            '- [x] 🔴 **Crítica** · algo ^debt-aaaa1111',
            '- [ ] 🟠 **Alta** · otra ^debt-bbbb2222',
            '  * [X] anidada ^debt-cccc3333',
            '- [x] sin id',
            '- [x] otro prefijo ^tarea-1',
        ]);

        expect(ChecklistState::checkedBlockIds($markdown))->toBe(['debt-aaaa1111', 'debt-cccc3333'])
            ->and(ChecklistState::checkedBlockIds('sin tareas'))->toBe([]);
    });
});
