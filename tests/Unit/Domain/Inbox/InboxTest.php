<?php

declare(strict_types=1);

use App\Domain\Diagram\FlowDirection;
use App\Domain\Inbox\DraftNote;
use App\Domain\Inbox\DraftNoteFormatter;
use App\Domain\Inbox\FenceMap;
use App\Domain\Inbox\FlowDetector;
use App\Domain\Inbox\HeadingStructurer;
use App\Domain\Inbox\MarkdownCleaner;
use Tests\Support\MermaidSyntaxValidator;

describe('MarkdownCleaner', function (): void {
    it('normaliza saltos, viñetas, listas, casillas, encabezados y espacios', function (): void {
        $raw = "\u{FEFF}Título   \r\n\r\n\r\n* uno\r\n+ dos\r\n• tres\r\n1) primero\r\n[ ] tarea\r\n- [] "
            . "otra\r\n#Encabezado sin espacio\r\n#etiqueta\r\n***\r\n";

        expect((new MarkdownCleaner())->clean($raw))->toBe(implode("\n", [
            'Título',
            '',
            '- uno',
            '- dos',
            '- tres',
            '1. primero',
            '- [ ] tarea',
            '- [ ] otra',
            '',
            '# Encabezado sin espacio',
            '',
            '#etiqueta',
            '---',
            '',
        ]));
    });

    it('nunca modifica bloques de código', function (): void {
        $raw = "Texto\n```php\n* no es viñeta   \n\n\n\n#nocambia\n```\nfin";

        expect((new MarkdownCleaner())->clean($raw))->toBe(
            "Texto\n\n```php\n* no es viñeta   \n\n\n\n#nocambia\n```\n\nfin\n",
        );
    });

    it('clasifica las líneas de los bloques de código', function (): void {
        expect(FenceMap::kinds(['a', '```', 'b', '```', '~~~', 'c']))->toBe([
            'text',
            'open',
            'code',
            'close',
            'open',
            'code',
        ]);
    });
});

describe('HeadingStructurer', function (): void {
    it('extrae el título, convierte etiquetas en encabezados y corrige niveles', function (): void {
        $structured = (new HeadingStructurer())->structure(implode("\n", [
            '# Reunión semanal',
            '',
            'Pendientes:',
            '- algo',
            '# Otro H1',
            '#### Salto de nivel',
        ]), 'Respaldo');

        expect($structured->title)->toBe('Reunión semanal')
            ->and($structured->body)->toBe("## Pendientes\n- algo\n## Otro H1\n### Salto de nivel\n");
    });

    it('usa una línea corta como título solo si hay más contenido', function (): void {
        $structurer = new HeadingStructurer();

        expect($structurer->structure("**Ideas:**\nalgo más", 'x')->title)->toBe('Ideas')
            ->and($structurer->structure('Solo una línea', 'Respaldo')->title)->toBe('Respaldo')
            ->and($structurer->structure('Solo una línea', 'Respaldo')->body)->toBe("Solo una línea\n")
            ->and($structurer->structure("- lista\n- más", 'Respaldo')->title)->toBe('Respaldo');
    });
});

describe('FlowDetector', function (): void {
    it('detecta cadenas de flechas y listas de pasos', function (): void {
        $flows = (new FlowDetector())->detect(implode("\n", [
            'Usuario -> Controlador → Caso de uso',
            'Caso de uso => Repositorio',
            '',
            'Proceso de despliegue:',
            '1. Compilar',
            '2) Probar',
            '3. Publicar',
            '',
            'Una sola flecha: A -> B',
            '`$a -> b -> c` en código no cuenta',
        ]));

        expect($flows)->toHaveCount(2)
            ->and($flows[0]->nodes)->toBe(['Usuario', 'Controlador', 'Caso de uso', 'Repositorio'])
            ->and($flows[0]->direction)->toBe(FlowDirection::LeftRight)
            ->and($flows[0]->lastLine)->toBe(1)
            ->and($flows[1]->nodes)->toBe(['Compilar', 'Probar', 'Publicar'])
            ->and($flows[1]->direction)->toBe(FlowDirection::TopDown)
            ->and(MermaidSyntaxValidator::errors($flows[1]->toDiagram()->render()))->toBe([]);
    });

    it('ignora listas numeradas que no describen un flujo', function (): void {
        expect((new FlowDetector())->detect("Compras:\n1. leche\n2. pan\n3. café"))->toBe([]);
    });
});

describe('DraftNoteFormatter', function (): void {
    it('convierte una nota cruda en una nota estructurada y enlazada', function (): void {
        $draft = new DraftNote(
            'Borradores/reunion.md',
            "reunión de arquitectura:\n\nAplicamos arquitectura limpia con laravel.\n\nFlujo de alta:\n1) "
                . "Formulario\n2) Controlador\n3) Repositorio\n",
            ['tags' => '#ideas, equipo', 'autor' => 'Ana'],
            new DateTimeImmutable('2026-12-01 10:00'),
        );

        $note = (new DraftNoteFormatter())->format($draft, new DateTimeImmutable('2026-12-10T12:00:00+00:00'));

        expect($note->title)->toBe('Reunión de arquitectura')
            ->and($note->fileName)->toBe('Reunión de arquitectura.md')
            ->and($note->body)
            ->toStartWith(
                "# Reunión de arquitectura\n\nAplicamos [[Clean Architecture|arquitectura limpia]] con [[Laravel]].",
            )
            ->and($note->body)->toContain("## Flujo de alta\n\n1. Formulario")
            ->and($note->body)->toContain('```mermaid')
            ->and($note->concepts)->toBe(['Clean Architecture', 'Laravel'])
            ->and($note->diagrams)->toBe(1)
            ->and($note->frontmatter['title'])->toBe('Reunión de arquitectura')
            ->and($note->frontmatter['created'])->toBe('2026-12-01')
            ->and($note->frontmatter['tags'])
            ->toBe(['ideas', 'equipo', 'clean-architecture', 'laravel', 'nota-procesada'])
            ->and($note->frontmatter['source'])->toBe('Borradores/reunion.md')
            ->and($note->frontmatter['autor'])->toBe('Ana');

        foreach (MermaidSyntaxValidator::blocks($note->body) as $block) {
            expect(MermaidSyntaxValidator::errors($block))->toBe([]);
        }
    });

    it('respeta el título del frontmatter y usa el nombre del archivo como respaldo', function (): void {
        $formatter = new DraftNoteFormatter();
        $now = new DateTimeImmutable('2026-12-10');

        expect(
            $formatter->format(new DraftNote('Inbox/x.md', "Primera línea\nmás", ['title' => 'Título fijo']), $now)
                ->title,
        )->toBe('Título fijo')
            ->and($formatter->format(new DraftNote('Inbox/mis_ideas-sueltas.md', '- solo lista'), $now)->title)
            ->toBe('Mis ideas sueltas');
    });
});
