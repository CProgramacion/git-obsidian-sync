<?php

declare(strict_types=1);

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Concept\CodeConceptDetector;
use App\Domain\Concept\Concept;
use App\Domain\Concept\ConceptCatalog;
use App\Domain\Concept\WikiLinker;
use App\Domain\Shared\InvalidValueException;

describe('Concept y ConceptCatalog', function (): void {
    it('genera enlaces de Obsidian con alias cuando el texto difiere', function (): void {
        $concept = ConceptCatalog::get(ConceptCatalog::CLEAN_ARCHITECTURE);

        expect($concept->link())->toBe('[[Clean Architecture]]')
            ->and($concept->link('clean architecture'))->toBe('[[Clean Architecture]]')
            ->and($concept->link('arquitectura limpia'))->toBe('[[Clean Architecture|arquitectura limpia]]')
            ->and($concept->link('arquitectura limpia', true))->toBe('[[Clean Architecture\|arquitectura limpia]]');
    });

    it('valida nombre, patrones y etiqueta', function (callable $factory): void {
        $factory();
    })->with([
        'sin patrones' => [fn () => new Concept('X', 'x', [])],
        'etiqueta inválida' => [fn () => new Concept('X', 'Con Espacios', ['x'])],
    ])->throws(InvalidValueException::class);

    it('rechaza conceptos desconocidos', function (): void {
        ConceptCatalog::get('Cobol');
    })->throws(InvalidValueException::class);
});

describe('WikiLinker', function (): void {
    it('enlaza la primera aparición de cada concepto con alias en español', function (): void {
        $linked = WikiLinker::withDefaultCatalog()->link(
            'Usamos arquitectura limpia, SOLID y laravel. Otra vez SOLID.',
        );

        expect($linked->text)->toBe(
            'Usamos [[Clean Architecture|arquitectura limpia]], [[SOLID]] y [[Laravel]]. Otra vez SOLID.',
        )
            ->and(array_map(static fn (Concept $c): string => $c->name, $linked->concepts))
            ->toBe(['Clean Architecture', 'SOLID', 'Laravel']);
    });

    it('no toca código, enlaces, URLs, encabezados ni comentarios HTML', function (): void {
        $text = implode("\n", [
            '## SOLID en el título',
            'Ver `SOLID` y [SOLID](https://solid.dev) o https://react.dev/learn',
            '<!-- laravel -->',
            '```',
            'react en código',
            '```',
            'Ya enlazado: [[React]]',
        ]);

        expect(WikiLinker::withDefaultCatalog()->link($text)->text)->toBe($text);
    });

    it('distingue palabras completas y mayúsculas cuando importa', function (): void {
        $linked = WikiLinker::withDefaultCatalog()->link(
            'PostgreSQL usa SQL; un objeto solid no es SOLID; MySQLite no cuenta.',
        );

        expect($linked->text)->toBe('[[PostgreSQL]] usa [[SQL]]; un objeto solid no es [[SOLID]]; MySQLite no cuenta.');
    });

    it('escapa el alias dentro de tablas', function (): void {
        expect(WikiLinker::withDefaultCatalog()->link('| capa | arquitectura limpia |')->text)
            ->toBe('| capa | [[Clean Architecture\|arquitectura limpia]] |');
    });
});

describe('CodeConceptDetector', function (): void {
    it('detecta arquitectura, frameworks y lenguajes a partir del código', function (): void {
        $files = [
            new FileAnalysis('app/Modules/Pagos/Http/PagoController.php', Language::Php, imports: [
                'Illuminate\\Http\\Request',
            ], types: [
                new TypeDefinition(
                    'PagoController',
                    'App\\PagoController',
                    TypeKind::ClassType,
                    dependencies: ['App\\CrearPagoUseCase'],
                ),
            ]),
            new FileAnalysis('app/Modules/Pagos/Application/CrearPagoUseCase.php', Language::Php, types: [
                new TypeDefinition(
                    'CrearPagoUseCase',
                    'App\\CrearPagoUseCase',
                    TypeKind::ClassType,
                    dependencies: ['App\\PagoRepositoryInterface'],
                ),
            ]),
            new FileAnalysis('app/Modules/Pagos/Domain/PagoRepositoryInterface.php', Language::Php, types: [
                new TypeDefinition('PagoRepositoryInterface', 'App\\PagoRepositoryInterface', TypeKind::InterfaceType),
            ]),
            new FileAnalysis('app/Modules/Pagos/Infrastructure/EloquentPagoRepository.php', Language::Php, types: [
                new TypeDefinition(
                    'EloquentPagoRepository',
                    'App\\EloquentPagoRepository',
                    TypeKind::ClassType,
                    implements: ['App\\PagoRepositoryInterface'],
                ),
            ]),
            new FileAnalysis('db/pagos.sql', Language::Sql, dialectHints: ['postgresql']),
            new FileAnalysis(
                'src/Pagos.tsx',
                Language::TypeScript,
                imports: ['react'],
                functions: [new FunctionInfo('Pagos', component: true)],
            ),
        ];

        $names = array_map(static fn (Concept $c): string => $c->name, (new CodeConceptDetector())->detect($files));

        expect($names)->toContain(
            'Clean Architecture',
            'SOLID',
            'POO',
            'Inyección de Dependencias',
            'Patrón Repositorio',
            'Laravel',
            'PHP',
            'React',
            'TypeScript',
            'PostgreSQL',
            'SQL',
        )
            ->and($names)->not->toContain('Symfony', 'MySQL', 'CQRS');
    });

    it('no inventa conceptos para módulos vacíos', function (): void {
        expect((new CodeConceptDetector())->detect([]))->toBe([]);
    });
});
