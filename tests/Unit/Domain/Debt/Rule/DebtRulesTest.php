<?php

declare(strict_types=1);

use App\Domain\Code\CodeMarker;
use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\MarkerType;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Domain\Debt\AuditContext;
use App\Domain\Debt\AuditThresholds;
use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Debt\Rule\HighComplexityRule;
use App\Domain\Debt\Rule\LayerViolationRule;
use App\Domain\Debt\Rule\LongMethodRule;
use App\Domain\Debt\Rule\MissingTestRule;
use App\Domain\Debt\Rule\PendingMarkerRule;
use App\Domain\Debt\TechnicalDebtAuditor;
use App\Domain\Debt\TestIndex;
use App\Domain\Shared\InvalidValueException;

/**
 * @param list<MethodInfo> $methods
 * @param list<string> $dependencies
 * @param list<string> $references
 */
function classWith(
    string $name,
    array $methods = [],
    array $dependencies = [],
    array $references = [],
    TypeKind $kind = TypeKind::ClassType,
): TypeDefinition {
    return new TypeDefinition(
        $name,
        'App\\' . $name,
        $kind,
        methods: $methods,
        dependencies: $dependencies,
        references: $references,
        startLine: 5,
    );
}

function publicMethod(string $name, int $lines = 5, int $complexity = 1): MethodInfo
{
    return new MethodInfo($name, Visibility::Public, startLine: 10, endLine: 10 + $lines - 1, complexity: $complexity);
}

/**
 * @param list<DebtItem> $items
 * @return list<string>
 */
function severities(array $items): array
{
    return array_map(static fn (DebtItem $item): string => $item->severity->value, $items);
}

describe('reglas de deuda técnica', function (): void {
    it('MissingTestRule: casos de uso sin test son de severidad alta', function (): void {
        $file = new FileAnalysis(
            'app/Application/RegistrarUseCase.php',
            Language::Php,
            types: [classWith('RegistrarUseCase', [publicMethod('execute')])],
        );

        $items = (new MissingTestRule())->evaluate($file, new AuditContext());

        expect($items)->toHaveCount(1)
            ->and($items[0]->severity)->toBe(DebtSeverity::High)
            ->and($items[0]->category)->toBe(DebtCategory::MissingTest)
            ->and($items[0]->message)->toContain('caso de uso `RegistrarUseCase`');
    });

    it('MissingTestRule: respeta tests existentes y omite tipos sin comportamiento', function (): void {
        $context = new AuditContext(tests: TestIndex::fromFiles(['tests/RespelControllerTest.php' => '']));
        $file = new FileAnalysis('app/Http/Controllers/RespelController.php', Language::Php, types: [
            classWith('RespelController', [publicMethod('index')]),
            classWith('PagoException', [publicMethod('x')]),
            classWith('Contrato', [publicMethod('x')], kind: TypeKind::InterfaceType),
            classWith('SinMetodos'),
        ]);

        expect((new MissingTestRule())->evaluate($file, $context))->toBe([]);
    });

    it('MissingTestRule: componentes y hooks sin test son de severidad baja', function (): void {
        $file = new FileAnalysis('src/features/Lista.tsx', Language::TypeScript, functions: [
            new FunctionInfo('Lista', component: true),
            new FunctionInfo('useLista', hook: true),
            new FunctionInfo('formatear'),
        ]);

        $items = (new MissingTestRule())->evaluate($file, new AuditContext());

        expect(severities($items))->toBe(['baja', 'baja'])
            ->and($items[0]->suggestion)->toContain('Lista.test.tsx');
    });

    it('LongMethodRule: marca métodos de más de 35 líneas (alta si duplican el umbral)', function (): void {
        $file = new FileAnalysis('a.php', Language::Php, types: [classWith('A', [
            publicMethod('corto', 35),
            publicMethod('largo', 36),
            publicMethod('enorme', 71),
        ])], functions: [new FunctionInfo('helper', startLine: 1, endLine: 50)]);

        $items = (new LongMethodRule())->evaluate($file, new AuditContext());

        expect(severities($items))->toBe(['media', 'alta', 'media'])
            ->and($items[0]->message)->toContain('`A::largo()` tiene 36 líneas');
    });

    it('HighComplexityRule: usa umbrales configurables', function (): void {
        $file = new FileAnalysis('a.php', Language::Php, types: [classWith('A', [
            publicMethod('simple', complexity: 5),
            publicMethod('enrevesado', complexity: 6),
            publicMethod('caotico', complexity: 11),
        ])]);

        $items = (new HighComplexityRule())->evaluate($file, new AuditContext(new AuditThresholds(35, 5)));

        expect(severities($items))->toBe(['alta', 'critica']);
    });

    it('PendingMarkerRule: asigna severidad por tipo de marcador', function (): void {
        $file = new FileAnalysis('a.php', Language::Php, markers: [
            new CodeMarker(MarkerType::Todo, 3, 'paginar'),
            new CodeMarker(MarkerType::Fixme, 4, 'falla con decimales'),
            new CodeMarker(MarkerType::Deprecated, 5, ''),
            new CodeMarker(MarkerType::Hack, 6, 'atajo'),
        ]);

        $items = (new PendingMarkerRule())->evaluate($file, new AuditContext());

        expect(severities($items))->toBe(['baja', 'alta', 'media', 'media'])
            ->and($items[0]->message)->toBe('TODO «paginar»')
            ->and($items[2]->message)->toBe('@deprecated');
    });

    it('LayerViolationRule: SQL o DB:: en un controlador es crítico', function (): void {
        $file = new FileAnalysis(
            'app/Http/Controllers/RespelController.php',
            Language::Php,
            types: [classWith('RespelController')],
            dataAccesses: [
                new DataAccess(DataAccessKind::DbFacade, 10, "DB::table('respel')", ['respel']),
                new DataAccess(DataAccessKind::DbFacade, 20, 'DB::select()'),
                new DataAccess(DataAccessKind::Schema, 30, 'Schema::create()'),
            ],
        );

        $items = (new LayerViolationRule())->evaluate($file, new AuditContext());

        expect($items)->toHaveCount(1)
            ->and($items[0]->severity)->toBe(DebtSeverity::Critical)
            ->and($items[0]->message)->toContain('líneas 10, 20');
    });

    it('LayerViolationRule: controladores que saltan la capa de casos de uso', function (): void {
        $file = new FileAnalysis('app/Http/Controllers/PagoController.php', Language::Php, types: [
            classWith('PagoController', dependencies: ['App\\Repositories\\PagoRepository']),
        ]);

        $items = (new LayerViolationRule())->evaluate($file, new AuditContext());

        expect($items)->toHaveCount(1)
            ->and($items[0]->severity)->toBe(DebtSeverity::Medium)
            ->and($items[0]->message)->toContain('saltándose la capa de casos de uso');
    });

    it('LayerViolationRule: el dominio no debe importar frameworks (salvo modelos Eloquent)', function (): void {
        $domain = new FileAnalysis(
            'src/Domain/Pago.php',
            Language::Php,
            imports: ['Illuminate\\Support\\Str', 'App\\Domain\\Monto'],
            types: [classWith('Pago')],
        );
        $eloquent = new FileAnalysis('src/Domain/Factura.php', Language::Php, imports: [
            'Illuminate\\Database\\Eloquent\\Model',
        ], types: [
            new TypeDefinition(
                'Factura',
                'App\\Domain\\Factura',
                TypeKind::ClassType,
                'Illuminate\\Database\\Eloquent\\Model',
            ),
        ]);

        $rule = new LayerViolationRule();

        expect($rule->evaluate($domain, new AuditContext()))->toHaveCount(1)
            ->and($rule->evaluate($eloquent, new AuditContext()))->toBe([]);
    });

    it('el auditor combina todas las reglas y ordena por severidad', function (): void {
        $file = new FileAnalysis('app/Http/Controllers/RespelController.php', Language::Php, types: [
            classWith('RespelController', [publicMethod('index', 50)]),
        ], markers: [new CodeMarker(MarkerType::Todo, 2, 'x')], dataAccesses: [
            new DataAccess(DataAccessKind::RawSql, 12, 'SELECT * FROM t', ['t']),
        ]);

        $report = TechnicalDebtAuditor::withDefaultRules()->audit([$file], new AuditContext());

        expect(severities($report->items()))->toBe(['critica', 'media', 'media', 'baja']);
    });

    it('valida los umbrales', function (): void {
        new AuditThresholds(0, 10);
    })->throws(InvalidValueException::class);
});
