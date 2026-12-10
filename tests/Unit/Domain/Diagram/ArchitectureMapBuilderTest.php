<?php

declare(strict_types=1);

use App\Domain\Code\ApiCall;
use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\RouteDefinition;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Diagram\ArchitectureMapBuilder;
use Tests\Support\MermaidSyntaxValidator;

/**
 * @return list<FileAnalysis>
 */
function respelModuleFiles(): array
{
    $ns = 'App\\Modules\\Respel\\';

    return [
        new FileAnalysis('app/Modules/Respel/Http/RespelController.php', Language::Php, types: [
            new TypeDefinition(
                'RespelController',
                $ns . 'Http\\RespelController',
                TypeKind::ClassType,
                dependencies: [$ns . 'Application\\RegistrarResiduoUseCase'],
            ),
        ], dataAccesses: [new DataAccess(DataAccessKind::DbFacade, 10, "DB::table('respel')", ['respel'])]),
        new FileAnalysis('app/Modules/Respel/Application/RegistrarResiduoUseCase.php', Language::Php, types: [
            new TypeDefinition(
                'RegistrarResiduoUseCase',
                $ns . 'Application\\RegistrarResiduoUseCase',
                TypeKind::ClassType,
                dependencies: [$ns . 'Domain\\ResiduoRepositoryInterface'],
                references: [$ns . 'Domain\\Residuo'],
            ),
        ]),
        new FileAnalysis('app/Modules/Respel/Domain/Residuo.php', Language::Php, types: [
            new TypeDefinition('Residuo', $ns . 'Domain\\Residuo', TypeKind::ClassType),
        ]),
        new FileAnalysis('app/Modules/Respel/Domain/ResiduoRepositoryInterface.php', Language::Php, types: [
            new TypeDefinition(
                'ResiduoRepositoryInterface',
                $ns . 'Domain\\ResiduoRepositoryInterface',
                TypeKind::InterfaceType,
            ),
        ]),
        new FileAnalysis('app/Modules/Respel/Infrastructure/PdoResiduoRepository.php', Language::Php, types: [
            new TypeDefinition(
                'PdoResiduoRepository',
                $ns . 'Infrastructure\\PdoResiduoRepository',
                TypeKind::ClassType,
                implements: [$ns . 'Domain\\ResiduoRepositoryInterface'],
            ),
        ], tablesReferenced: ['respel']),
        new FileAnalysis('app/Modules/Respel/Database/respel.sql', Language::Sql, tablesDefined: ['respel']),
        new FileAnalysis('src/features/respel/RespelList.tsx', Language::TypeScript, functions: [
            new FunctionInfo('RespelList', component: true),
        ], apiCalls: [new ApiCall('GET', '/api/respel?sede=1')]),
    ];
}

describe('ArchitectureMapBuilder', function (): void {
    it('dibuja la cadena real Vista/Endpoint → Controlador → Caso de uso → Repositorio → BD', function (): void {
        $routes = [new FileAnalysis('routes/api.php', Language::Php, routes: [
            new RouteDefinition('GET', '/api/respel', 'App\\Modules\\Respel\\Http\\RespelController', 'index'),
            new RouteDefinition('GET', '/api/otro', 'App\\Otro\\OtroController', 'index'),
        ])];

        $diagram = (new ArchitectureMapBuilder())->build(respelModuleFiles(), $routes);
        $mermaid = $diagram->render();

        expect(MermaidSyntaxValidator::errors($mermaid))->toBe([])
            ->and($mermaid)->toContain('subgraph sg_vista["Vista / Endpoint"]')
            ->and($mermaid)->toContain('n_RespelList -->|"GET"| n_GET_api_respel')
            ->and($mermaid)->toContain('n_GET_api_respel -->|"index"| n_RespelController')
            ->and($mermaid)->toContain('n_RespelController --> n_RegistrarResiduoUseCase')
            ->and($mermaid)->toContain('n_RegistrarResiduoUseCase --> n_ResiduoRepositoryInterface')
            ->and($mermaid)->toContain('n_PdoResiduoRepository -.->|"implementa"| n_ResiduoRepositoryInterface')
            ->and($mermaid)->toContain('n_PdoResiduoRepository --> n_tabla_respel')
            ->and($mermaid)->toContain('n_RespelController --> n_tabla_respel')
            ->and($mermaid)->not->toContain('/api/otro');
    });

    it('devuelve las rutas del módulo para el resumen funcional', function (): void {
        $routes = [new FileAnalysis('routes/api.php', Language::Php, routes: [
            new RouteDefinition('GET', '/api/respel', 'RespelController', 'index'),
            new RouteDefinition('GET', '/api/otro', 'App\\Otro\\OtroController', 'index'),
        ])];

        $found = (new ArchitectureMapBuilder())->routesForModule(respelModuleFiles(), $routes);

        expect(array_map(static fn (RouteDefinition $r): string => $r->label(), $found))->toBe(['GET /api/respel']);
    });

    it('agrupa el dominio cuando tiene demasiadas clases', function (): void {
        $files = [];
        for ($i = 1; $i <= ArchitectureMapBuilder::MAX_DOMAIN_NODES + 2; $i++) {
            $files[] = new FileAnalysis("src/Domain/Entidad{$i}.php", Language::Php, types: [
                new TypeDefinition("Entidad{$i}", "App\\Domain\\Entidad{$i}", TypeKind::ClassType),
            ]);
        }
        $files[] = new FileAnalysis('src/Application/CrearUseCase.php', Language::Php, types: [
            new TypeDefinition(
                'CrearUseCase',
                'App\\Application\\CrearUseCase',
                TypeKind::ClassType,
                references: ['App\\Domain\\Entidad1', 'App\\Domain\\Entidad2'],
            ),
        ]);

        $mermaid = (new ArchitectureMapBuilder())->build($files)->render();

        expect($mermaid)->toContain('Modelo de dominio (10 clases)')
            ->and(substr_count($mermaid, 'n_CrearUseCase -->'))->toBe(1)
            ->and(MermaidSyntaxValidator::errors($mermaid))->toBe([]);
    });

    it('muestra un nodo explicativo si no hay componentes', function (): void {
        $mermaid = (new ArchitectureMapBuilder())->build([new FileAnalysis('README.md', Language::Other)])->render();

        expect($mermaid)->toContain('Sin componentes de arquitectura detectados')
            ->and(MermaidSyntaxValidator::errors($mermaid))->toBe([]);
    });

    it('deduce la tabla de los modelos Eloquent', function (): void {
        $files = [new FileAnalysis('app/Models/Factura.php', Language::Php, types: [
            new TypeDefinition(
                'Factura',
                'App\\Models\\Factura',
                TypeKind::ClassType,
                'Illuminate\\Database\\Eloquent\\Model',
            ),
        ])];

        expect((new ArchitectureMapBuilder())->build($files)->render())->toContain('n_Factura --> n_tabla_facturas');
    });
});
