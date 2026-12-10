<?php

declare(strict_types=1);

use App\Domain\Code\ApiCall;
use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\EndpointPath;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\MarkerType;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\RouteDefinition;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Domain\Shared\InvalidValueException;

describe('modelo de análisis de código', function (): void {
    it('normaliza rutas HTTP del backend y del frontend', function (string $raw, string $normalized): void {
        expect(EndpointPath::normalize($raw))->toBe($normalized);
    })->with([
        ['/api/respel/{id}', '/api/respel/{}'],
        ['/api/respel/:id/', '/api/respel/{}'],
        ['/api/respel/${id}?sede=1', '/api/respel/{}'],
        ['https://example.com/api//respel#top', '/api/respel'],
        ['api/respel', '/api/respel'],
    ]);

    it('etiqueta rutas y llamadas HTTP', function (): void {
        $route = new RouteDefinition('post', 'api/respel', 'App\\Http\\RespelController', 'store');

        expect($route->label())->toBe('POST /api/respel')
            ->and($route->controllerShortName())->toBe('RespelController')
            ->and((new ApiCall('', '/api/x'))->label())->toBe('GET /api/x')
            ->and((new RouteDefinition('', '/x'))->method)->toBe('ANY');
    });

    it('calcula métricas de métodos y funciones', function (): void {
        $method = new MethodInfo('__construct', Visibility::Public, ['int $a'], null, 10, 14, 3);
        $function = new FunctionInfo('suma', ['int $a', 'int $b'], 'int', 1, 3);

        expect($method->lineCount())->toBe(5)
            ->and($method->isConstructor())->toBeTrue()
            ->and($method->isMagic())->toBeTrue()
            ->and($method->signature())->toBe('__construct(int $a)')
            ->and($function->signature())->toBe('suma(int $a, int $b): int')
            ->and($function->lineCount())->toBe(3);
    });

    it('valida rangos de líneas y complejidad', function (callable $factory): void {
        $factory();
    })->with([
        'método invertido' => [fn () => new MethodInfo('x', Visibility::Public, startLine: 10, endLine: 5)],
        'complejidad cero' => [fn () => new MethodInfo('x', Visibility::Public, complexity: 0)],
        'función invertida' => [fn () => new FunctionInfo('x', startLine: 0)],
        'tipo sin nombre' => [fn () => new TypeDefinition(' ', 'X', TypeKind::ClassType)],
    ])->throws(InvalidValueException::class);

    it('agrega información del archivo', function (): void {
        $type = new TypeDefinition(
            'Respel',
            'App\\Models\\Respel',
            TypeKind::ClassType,
            'Model',
            tableName: 'respel',
            methods: [
                new MethodInfo('total', Visibility::Public),
                new MethodInfo('calcular', Visibility::Private),
                new MethodInfo('__toString', Visibility::Public),
            ],
        );
        $file = new FileAnalysis(
            'app/Models/Respel.test.php',
            Language::Php,
            types: [$type],
            functions: [new FunctionInfo('Lista', component: true), new FunctionInfo('ayuda')],
            dataAccesses: [new DataAccess(DataAccessKind::RawSql, 3, 'SELECT', ['sedes'])],
            tablesDefined: ['respel'],
            tablesReferenced: ['usuarios'],
        );

        expect($file->fileName())->toBe('Respel.test.php')
            ->and($file->directory())->toBe('app/Models')
            ->and($file->stem())->toBe('Respel')
            ->and($file->tables())->toBe(['respel', 'sedes', 'usuarios'])
            ->and($file->components())->toHaveCount(1)
            ->and($file->hasStructure())->toBeTrue()
            ->and($file->primaryType()?->namespace())->toBe('App\\Models')
            ->and($type->publicMethods())->toHaveCount(1)
            ->and($type->method('CALCULAR')?->name)->toBe('calcular')
            ->and($type->extendsShortName())->toBe('Model')
            ->and(FileAnalysis::empty('x.sql')->language)->toBe(Language::Sql)
            ->and(DataAccessKind::Schema->isQuery())->toBeFalse();
    });

    it('reconoce lenguajes y marcadores', function (): void {
        expect(Language::fromPath('a/B.TSX'))->toBe(Language::TypeScript)
            ->and(Language::fromPath('a.mjs'))->toBe(Language::JavaScript)
            ->and(Language::fromPath('x.md'))->toBe(Language::Other)
            ->and(MarkerType::fromToken('@Deprecated'))->toBe(MarkerType::Deprecated)
            ->and(MarkerType::fromToken('fixme'))->toBe(MarkerType::Fixme)
            ->and(MarkerType::fromToken('nada'))->toBeNull();
    });
});
