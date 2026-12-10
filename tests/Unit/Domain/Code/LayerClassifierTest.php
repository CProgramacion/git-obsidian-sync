<?php

declare(strict_types=1);

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\Layer;
use App\Domain\Code\LayerClassifier;
use App\Domain\Code\RouteDefinition;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;

function typeNamed(string $name, ?string $extends = null): TypeDefinition
{
    return new TypeDefinition($name, 'App\\' . $name, TypeKind::ClassType, $extends);
}

describe('LayerClassifier', function (): void {
    it('clasifica tipos por sufijo, herencia y carpeta', function (
        string $name,
        string $path,
        ?string $extends,
        Layer $layer,
    ): void {
        expect((new LayerClassifier())->classifyType(typeNamed($name, $extends), $path))->toBe($layer);
    })->with([
        'controlador' => ['RespelController', 'app/Http/Controllers/RespelController.php', null, Layer::Controller],
        'form request' => ['StoreRespelRequest', 'app/Http/Requests/StoreRespelRequest.php', null, Layer::Controller],
        'comando de consola' => [
            'SyncCommand',
            'src/Presentation/Cli/Command/SyncCommand.php',
            null,
            Layer::Controller,
        ],
        'caso de uso' => [
            'RegistrarResiduoUseCase',
            'app/Modules/Respel/Application/RegistrarResiduoUseCase.php',
            null,
            Layer::UseCase,
        ],
        'servicio' => ['PagoService', 'app/Services/PagoService.php', null, Layer::UseCase],
        'mensaje CQRS en Application' => [
            'CrearPagoCommand',
            'src/Application/CrearPagoCommand.php',
            null,
            Layer::UseCase,
        ],
        'repositorio' => [
            'ResiduoRepositoryInterface',
            'src/Domain/ResiduoRepositoryInterface.php',
            null,
            Layer::Repository,
        ],
        'persistencia por carpeta' => [
            'ResiduoMapper',
            'src/Infrastructure/Persistence/ResiduoMapper.php',
            null,
            Layer::Repository,
        ],
        'modelo eloquent' => [
            'Respel',
            'app/Models/Respel.php',
            'Illuminate\\Database\\Eloquent\\Model',
            Layer::Domain,
        ],
        'entidad por carpeta' => ['Residuo', 'src/Domain/Residuo.php', null, Layer::Domain],
        'migración' => [
            'CreateRespelTable',
            'database/migrations/2026_create_respel.php',
            'Illuminate\\Database\\Migrations\\Migration',
            Layer::Database,
        ],
        'proveedor' => ['AppServiceProvider', 'app/Providers/AppServiceProvider.php', null, Layer::Config],
        'test' => ['RespelControllerTest', 'tests/Feature/RespelControllerTest.php', null, Layer::Test],
        'otro' => ['Helpers', 'lib/Helpers.php', null, Layer::Other],
        'clase TS de vista' => ['RespelStore', 'src/features/respel/RespelStore.ts', null, Layer::View],
    ]);

    it('clasifica archivos sin tipos', function (string $path, Language $language, Layer $layer): void {
        $file = new FileAnalysis($path, $language);

        expect((new LayerClassifier())->classifyFile($file))->toBe($layer);
    })->with([
        'sql' => ['database/esquema.sql', Language::Sql, Layer::Database],
        'blade' => ['resources/views/respel/index.blade.php', Language::Php, Layer::View],
        'rutas' => ['routes/web.php', Language::Php, Layer::Endpoint],
        'componente react' => ['src/features/respel/RespelList.tsx', Language::TypeScript, Layer::View],
        'configuración vite' => ['vite.config.ts', Language::TypeScript, Layer::Config],
        'test de frontend' => ['src/features/respel/RespelList.test.tsx', Language::TypeScript, Layer::Test],
        'config php' => ['config/app.php', Language::Php, Layer::Config],
    ]);

    it('detecta modelos Eloquent', function (): void {
        $classifier = new LayerClassifier();

        expect($classifier->isEloquentModel(typeNamed('User', 'Illuminate\\Foundation\\Auth\\User')))->toBeTrue()
            ->and($classifier->isEloquentModel(typeNamed('User', 'App\\Base')))->toBeFalse();
    });

    it('usa las rutas declaradas para identificar endpoints', function (): void {
        $file = new FileAnalysis(
            'app/Modules/Respel/routes.php',
            Language::Php,
            routes: [new RouteDefinition('get', '/x')],
        );

        expect((new LayerClassifier())->classifyFile($file))->toBe(Layer::Endpoint)
            ->and(Layer::Controller->order())->toBeLessThan(Layer::UseCase->order())
            ->and(Layer::Test->isArchitectural())->toBeFalse();
    });
});
