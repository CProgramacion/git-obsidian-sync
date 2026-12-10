<?php

declare(strict_types=1);

use App\Infrastructure\Vault\FilesystemVaultReader;
use Tests\Support\TemporaryDirectory;

describe('FilesystemVaultReader', function (): void {
    it('lista notas Markdown de una carpeta ignorando ocultas y otros formatos', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            mkdir($vault . '/Borradores/sub', 0775, true);
            foreach (['b.md', 'a.MD', '.oculta.md', 'imagen.png', 'sub/anidada.md'] as $file) {
                file_put_contents($vault . '/Borradores/' . $file, 'x');
            }

            $reader = new FilesystemVaultReader();

            expect($reader->listNotes($vault, 'Borradores'))->toBe(['Borradores/a.MD', 'Borradores/b.md'])
                ->and($reader->listNotes($vault, 'NoExiste'))->toBe([])
                ->and($reader->exists($vault, 'Borradores/b.md'))->toBeTrue();
        } finally {
            TemporaryDirectory::remove($vault);
        }
    });

    it('lee frontmatter, cuerpo y fecha de modificación', function (): void {
        $vault = TemporaryDirectory::create();
        try {
            file_put_contents($vault . '/con.md', "---\ntags: [x]\n---\nCuerpo\n");
            file_put_contents($vault . '/roto.md', "---\ntags: [x\n---\nCuerpo\n");
            $reader = new FilesystemVaultReader();

            $note = $reader->readNote($vault, 'con.md');
            $broken = $reader->readNote($vault, 'roto.md');

            expect($note?->frontmatter)->toBe(['tags' => ['x']])
                ->and($note?->body)->toBe("Cuerpo\n")
                ->and($note?->modifiedAt)->not->toBeNull()
                ->and($broken?->frontmatter)->toBe([])
                ->and($broken?->body)->toContain('tags: [x')
                ->and($reader->readNote($vault, 'no.md'))->toBeNull();
        } finally {
            TemporaryDirectory::remove($vault);
        }
    });
});
