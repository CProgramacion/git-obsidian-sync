<?php

declare(strict_types=1);

use App\Domain\Code\Language;
use App\Domain\Code\MarkerType;
use App\Infrastructure\Analysis\CompositeCodeAnalyzer;
use App\Infrastructure\Analysis\MarkerExtractor;
use App\Infrastructure\Analysis\Php\ComplexityCalculator;
use App\Infrastructure\Analysis\Script\SourceScanner;
use App\Infrastructure\Analysis\Sql\SqlInspector;
use App\Infrastructure\Analysis\SqlRegexAnalyzer;
use PhpParser\ParserFactory;

describe('SqlRegexAnalyzer y SqlInspector', function (): void {
    it('analiza scripts SQL: tablas, rutinas, dialecto y marcadores', function (): void {
        $sql = <<<'SQL'
            -- TODO: particionar por año
            CREATE TABLE IF NOT EXISTS public."respel_residuos" (
                id BIGSERIAL PRIMARY KEY,
                sede_id INT REFERENCES sedes(id),
                datos JSONB
            );
            /* FIXME: revisar índice
               compuesto */
            CREATE INDEX idx_sede ON respel_residuos (sede_id);
            CREATE OR REPLACE FUNCTION total_kg() RETURNS numeric AS $$
                SELECT sum(peso) FROM respel_residuos;
            $$ LANGUAGE sql;
            CREATE VIEW vista_resumen AS SELECT * FROM respel_residuos;
            SQL;

        $file = (new SqlRegexAnalyzer())->analyze('db/respel.sql', $sql);

        expect($file->language)->toBe(Language::Sql)
            ->and($file->tablesDefined)->toBe(['respel_residuos', 'vista_resumen'])
            ->and($file->tablesReferenced)->toBe(['sedes'])
            ->and($file->dialectHints)->toBe(['postgresql'])
            ->and($file->functions[0]->name)->toBe('total_kg')
            ->and($file->functions[0]->startLine)->toBe(10)
            ->and($file->functions[0]->endLine)->toBe(12)
            ->and(array_map(static fn ($m): string => $m->type->value . '@' . $m->line, $file->markers))
            ->toBe(['TODO@1', 'FIXME@7']);
    });

    it('reconoce sentencias, tablas y dialectos', function (): void {
        $inspector = new SqlInspector();

        expect($inspector->isStatement("  select id, nombre\n from usuarios"))->toBeTrue()
            ->and($inspector->isStatement('INSERT INTO pagos (id) VALUES (1)'))->toBeTrue()
            ->and($inspector->isStatement('WITH t AS (SELECT 1) SELECT * FROM t'))->toBeTrue()
            ->and($inspector->isStatement('Seleccione una opción del menú'))->toBeFalse()
            ->and($inspector->isStatement('select'))->toBeFalse()
            ->and(
                $inspector->referencedTables(
                    'SELECT * FROM `ventas` v LEFT JOIN [dbo].[clientes] c ON 1 = 1 FROM LATERAL x',
                ),
            )
            ->toBe(['clientes', 'ventas'])
            ->and($inspector->dialectHints('CREATE TABLE x (id INT AUTO_INCREMENT) ENGINE=InnoDB'))->toBe(['mysql'])
            ->and($inspector->dialectHints('SELECT TOP (10) * FROM x'))->toBe(['sqlserver'])
            ->and($inspector->snippet(str_repeat('a ', 50), 10))->toBe('a a a a a…');
    });
});

describe('utilidades de análisis', function (): void {
    it('el escáner separa comentarios y cadenas conservando offsets', function (): void {
        $source = (new SourceScanner())->scan(
            "const a = 'x // no'; // sí\n" . 'const b = `t ${c + \'}\'} f`; /* bloque' . "\n2 */",
        );

        expect(strlen($source->masked))->toBe(strlen($source->original))
            ->and(substr_count($source->masked, "\n"))->toBe(2)
            ->and(array_map(static fn (array $c): string => $c[0], $source->comments))
            ->toBe(['// sí', "/* bloque\n2 */"])
            ->and($source->strings[0][0])->toBe('x // no')
            ->and($source->masked)->not->toContain('// no')
            ->and($source->lineAt(strpos($source->original, '/*') ?: 0))->toBe(2);
    });

    it('el extractor de marcadores ignora el "todo" del español', function (): void {
        $markers = (new MarkerExtractor())->fromComment(
            "/**\n * Revisa todo el flujo.\n * TODO: validar\n * XXX revisar\n */",
            10,
        );

        expect(array_map(static fn ($m): string => $m->type->value . '@' . $m->line . ':' . $m->text, $markers))
            ->toBe(['TODO@12:validar', 'XXX@13:revisar'])
            ->and($markers[0]->type)->toBe(MarkerType::Todo);
    });

    it('calcula la complejidad ciclomática sin contar closures anidadas', function (): void {
        $ast = (new ParserFactory())->createForNewestSupportedVersion()->parse(<<<'PHP'
            <?php
            if ($a || $b) {} elseif ($c) {}
            while ($d) { $x = $e ?? $f; }
            try {} catch (Exception) {}
            switch ($g) { case 1: break; default: break; }
            $h = fn () => $i ? 1 : 2;
            PHP) ?? [];

        expect((new ComplexityCalculator())->calculate($ast))->toBe(8)
            ->and((new ComplexityCalculator())->calculate(null))->toBe(1);
    });

    it('el analizador compuesto delega por extensión', function (): void {
        $analyzer = CompositeCodeAnalyzer::withDefaultAnalyzers();

        expect($analyzer->supports('a.php'))->toBeTrue()
            ->and($analyzer->supports('a.tsx'))->toBeTrue()
            ->and($analyzer->supports('a.sql'))->toBeTrue()
            ->and($analyzer->supports('README.md'))->toBeFalse()
            ->and($analyzer->analyze('a.sql', 'CREATE TABLE t (id int);')->tablesDefined)->toBe(['t'])
            ->and($analyzer->analyze('README.md', '# x')->language)->toBe(Language::Other);
    });
});
