<?php

declare(strict_types=1);

use App\Domain\Note\AutoSection;
use App\Infrastructure\Vault\AutoSectionMerger;
use App\Infrastructure\Vault\FrontmatterCodec;
use App\Infrastructure\Vault\MalformedNoteException;

describe('FrontmatterCodec', function (): void {
    it('separa y vuelve a componer el frontmatter YAML', function (): void {
        $codec = new FrontmatterCodec();
        $split = $codec->split("---\r\ntitle: Hola\r\ncreated: 2026-12-10\r\ntags: [a, b]\r\n---\r\n# Cuerpo\r\n");

        expect($split->valid)->toBeTrue()
            ->and($split->frontmatter)->toBe(['title' => 'Hola', 'created' => '2026-12-10', 'tags' => ['a', 'b']])
            ->and($split->body)->toBe("# Cuerpo\n")
            ->and($codec->render(['title' => 'Hola', 'tags' => ['a']]))->toBe("---\ntitle: Hola\ntags:\n  - a\n---\n")
            ->and($codec->render([]))->toBe('');
    });

    it('distingue notas sin frontmatter, frontmatter vacío e inválido', function (): void {
        $codec = new FrontmatterCodec();

        expect($codec->split("# Solo cuerpo\n")->frontmatter)->toBeNull()
            ->and($codec->split("---\n---\ncuerpo")->frontmatter)->toBe([])
            ->and($codec->split("---\ntitle: [roto\n---\ncuerpo")->valid)->toBeFalse()
            ->and($codec->split("---\n- lista\n---\n")->valid)->toBeFalse()
            ->and($codec->split("---\ntitle: x\nsin cierre")->frontmatter)->toBeNull()
            ->and($codec->split("---\nfecha: 2026-12-10 10:30:00\n---\n")->frontmatter)
            ->toBe(['fecha' => '2026-12-10T10:30:00+00:00']);
    });
});

describe('AutoSectionMerger', function (): void {
    it('reemplaza solo el bloque con la misma clave y respeta lo manual', function (): void {
        $merger = new AutoSectionMerger();
        $body = implode("\n", [
            '# Nota',
            'Mi introducción manual.',
            $merger->render(new AutoSection('documentacion', 'viejo')),
            'Entre bloques (manual).',
            $merger->render(new AutoSection('radar-deuda', 'radar')),
            '## Notas manuales',
            'Lo mío.',
        ]);

        $merged = $merger->merge($body, [new AutoSection('documentacion', 'nuevo')]);

        expect($merged)->toContain("<!-- seccion: documentacion -->\nnuevo\n<!-- AUTO-GENERATED:END -->")
            ->and($merged)->not->toContain('viejo')
            ->and($merged)->toContain('radar')
            ->and($merged)->toContain("Mi introducción manual.\n")
            ->and($merged)->toContain("Entre bloques (manual).\n")
            ->and($merged)->toEndWith("## Notas manuales\nLo mío.")
            ->and($merger->keys($merged))->toBe(['documentacion', 'radar-deuda']);
    });

    it('añade bloques nuevos tras el último bloque existente o al final', function (): void {
        $merger = new AutoSectionMerger();
        $withBlock = $merger->render(new AutoSection('a', 'A')) . "\n\n## Notas manuales\n";
        $withoutBlocks = "# Nota a mano\n\ntexto\n";

        expect($merger->merge($withBlock, [new AutoSection('b', 'B')]))
            ->toBe(
                $merger->render(new AutoSection('a', 'A')) . "\n\n" . $merger
                    ->render(new AutoSection('b', 'B')) . "\n\n## Notas manuales\n",
            )
            ->and($merger->merge($withoutBlocks, [new AutoSection('b', 'B')]))
            ->toBe("# Nota a mano\n\ntexto\n\n" . $merger->render(new AutoSection('b', 'B')) . "\n");
    });

    it('ignora marcadores dentro de bloques de código', function (): void {
        $merger = new AutoSectionMerger();
        $body = "```\n<!-- AUTO-GENERATED:START -->\n```\n" . $merger->render(new AutoSection('a', 'A'));

        expect($merger->keys($body))->toBe(['a']);
    });

    it('detecta marcadores desbalanceados para no perder contenido', function (string $body): void {
        (new AutoSectionMerger())->merge($body, [new AutoSection('a', 'x')]);
    })->with([
        'sin END' => ["<!-- AUTO-GENERATED:START -->\ncontenido"],
        'END suelto' => ["texto\n<!-- AUTO-GENERATED:END -->"],
        'START anidado' => [
            "<!-- AUTO-GENERATED:START -->\n<!-- AUTO-GENERATED:START -->\n<!-- AUTO-GENERATED:END -->",
        ],
    ])->throws(MalformedNoteException::class);
});
