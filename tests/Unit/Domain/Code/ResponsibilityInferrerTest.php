<?php

declare(strict_types=1);

use App\Domain\Code\ApiCall;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\ResponsibilityInferrer;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;

describe('ResponsibilityInferrer', function (): void {
    it('prefiere el docblock cuando existe', function (): void {
        $type = new TypeDefinition('X', 'App\\X', TypeKind::ClassType, summary: 'Calcula   impuestos');

        expect((new ResponsibilityInferrer())->forType($type, 'src/X.php'))->toBe('Calcula impuestos.');
    });

    it('describe tipos por convenciones de nombres', function (
        string $name,
        TypeKind $kind,
        ?string $extends,
        string $expected,
    ): void {
        $type = new TypeDefinition($name, 'App\\' . $name, $kind, $extends);

        expect((new ResponsibilityInferrer())->forType($type, 'app/' . $name . '.php'))->toBe($expected);
    })->with([
        [
            'RespelController',
            TypeKind::ClassType,
            null,
            'Atiende las peticiones HTTP de respel y delega la lógica en la capa de aplicación.',
        ],
        [
            'RegistrarResiduoUseCase',
            TypeKind::ClassType,
            null,
            'Caso de uso «Registrar residuo»: orquesta la lógica de negocio de esta operación.',
        ],
        ['PdoResiduoRepository', TypeKind::ClassType, null, 'Implementa el acceso a datos de residuo (con PDO).'],
        ['ResiduoRepositoryInterface', TypeKind::InterfaceType, null, 'Contrato de persistencia para residuo.'],
        ['HasUuid', TypeKind::TraitType, null, 'Comportamiento reutilizable: has uuid.'],
        ['EstadoPago', TypeKind::EnumType, null, 'Enumeración de los valores posibles de estado pago.'],
        [
            'Respel',
            TypeKind::ClassType,
            'Illuminate\\Database\\Eloquent\\Model',
            'Modelo Eloquent que representa la tabla «respels».',
        ],
        ['APIClient', TypeKind::ClassType, null, 'Cliente de integración con API.'],
    ]);

    it('describe componentes, hooks y archivos sin tipos', function (): void {
        $inferrer = new ResponsibilityInferrer();
        $file = new FileAnalysis(
            'src/RespelList.tsx',
            Language::TypeScript,
            apiCalls: [new ApiCall('get', '/api/respel')],
        );

        expect($inferrer->forFunction(new FunctionInfo('RespelList', component: true), $file))
            ->toBe('Componente de interfaz «RespelList» que consume `GET /api/respel`.')
            ->and($inferrer->forFunction(new FunctionInfo('useResiduos', hook: true), $file))
            ->toBe('Hook de React que encapsula residuos.')
            ->and($inferrer->forFile(new FileAnalysis('db/esquema.sql', Language::Sql, tablesDefined: ['respel'])))
            ->toBe('Script SQL que define `respel`.')
            ->and($inferrer->forFile(new FileAnalysis('tests/Unit/XTest.php', Language::Php)))
            ->toBe('Pruebas automatizadas.');
    });

    it('deduce el nombre de tabla de Laravel', function (string $class, string $table): void {
        expect(ResponsibilityInferrer::conventionalTable($class))->toBe($table);
    })->with([
        ['Respel', 'respels'],
        ['Category', 'categories'],
        ['Address', 'addresses'],
        ['OrderItem', 'order_items'],
    ]);
});
