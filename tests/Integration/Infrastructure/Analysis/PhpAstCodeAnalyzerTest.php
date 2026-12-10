<?php

declare(strict_types=1);

use App\Domain\Code\DataAccessKind;
use App\Domain\Code\Language;
use App\Domain\Code\MarkerType;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Infrastructure\Analysis\PhpAstCodeAnalyzer;

describe('PhpAstCodeAnalyzer', function (): void {
    it('extrae namespace, imports, clases, métodos, visibilidad, inyección y complejidad', function (): void {
        $code = <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Pagos\Http;

            use App\Pagos\Application\{CrearPagoUseCase, ListarPagosUseCase};
            use Illuminate\Http\Request;

            /**
             * Gestiona pagos por HTTP.
             *
             * @internal
             */
            final class PagoController extends BaseController implements \JsonSerializable
            {
                public function __construct(private CrearPagoUseCase $crear, ?ListarPagosUseCase $listar = null)
                {
                }

                /** Crea un pago. */
                public function store(Request $request, int ...$ids): array
                {
                    if ($request->has('a') && $request->has('b')) {
                        return [];
                    }

                    foreach ($ids as $id) {
                        $x = $id > 0 ? $id : null;
                    }

                    $fn = function () { if (true) { return 1; } };

                    return match ($request->tipo) { 'a' => [1], 'b' => [2], default => [] };
                }

                protected static function ayuda(): void {}

                private function privado(): void {}

                public function jsonSerialize(): mixed { return new Recibo(); }
            }

            interface Pagable { public function pagar(): void; }
            trait ConUuid {}
            enum Estado: string { case Pendiente = 'p'; }
            PHP;

        $file = (new PhpAstCodeAnalyzer())->analyze('app/Pagos/Http/PagoController.php', $code);
        $controller = $file->types[0];
        $store = $controller->method('store');

        expect($file->language)->toBe(Language::Php)
            ->and($file->parseError)->toBeNull()
            ->and($file->namespace)->toBe('App\\Pagos\\Http')
            ->and($file->imports)
            ->toBe(
                [
                    'App\\Pagos\\Application\\CrearPagoUseCase',
                    'App\\Pagos\\Application\\ListarPagosUseCase',
                    'Illuminate\\Http\\Request',
                ],
            )
            ->and(array_map(static fn ($t): string => $t->kind->value . ':' . $t->name, $file->types))
            ->toBe(['clase:PagoController', 'interfaz:Pagable', 'trait:ConUuid', 'enum:Estado'])
            ->and($controller->fullName)->toBe('App\\Pagos\\Http\\PagoController')
            ->and($controller->extends)->toBe('App\\Pagos\\Http\\BaseController')
            ->and($controller->implements)->toBe(['JsonSerializable'])
            ->and($controller->isFinal)->toBeTrue()
            ->and($controller->summary)->toBe('Gestiona pagos por HTTP.')
            ->and($controller->dependencies)
            ->toBe(['App\\Pagos\\Application\\CrearPagoUseCase', 'App\\Pagos\\Application\\ListarPagosUseCase'])
            ->and($controller->references)->toBe(['App\\Pagos\\Http\\Recibo', 'Illuminate\\Http\\Request'])
            ->and($store?->signature())->toBe('store(Request $request, int ...$ids): array')
            ->and($store?->summary)->toBe('Crea un pago.')
            ->and($store?->complexity)->toBe(7)
            ->and($controller->method('ayuda')?->visibility)->toBe(Visibility::Protected)
            ->and($controller->method('ayuda')?->isStatic)->toBeTrue()
            ->and($controller->method('privado')?->visibility)->toBe(Visibility::Private)
            ->and(array_map(static fn ($m): string => $m->name, $controller->publicMethods()))
            ->toBe(['store', 'jsonSerialize'])
            ->and($file->types[1]->methods[0]->isAbstract)->toBeTrue()
            ->and($file->types[1]->kind)->toBe(TypeKind::InterfaceType);
    });

    it('detecta DB::, SQL directo, PDO, Schema, tablas Eloquent, marcadores y dialecto', function (): void {
        $code = <<<'PHP'
            <?php
            namespace App\Models;

            use Illuminate\Database\Eloquent\Model;
            use Illuminate\Support\Facades\DB;
            use Illuminate\Support\Facades\Schema;

            class Factura extends Model
            {
                protected $table = 'facturas_emitidas';

                // TODO: mover a un repositorio
                public function totales(): array
                {
                    $a = DB::table('facturas_emitidas')->sum('total');
                    $b = DB::select('SELECT id FROM facturas_emitidas JOIN clientes USING (cliente_id) RETURNING id');
                    $pdo = new \PDO('sqlite::memory:');
                    $sql = "UPDATE clientes SET activo = 1 WHERE id = {$this->id}";
                    Schema::create('auditoria', fn () => null);
                    /** @deprecated usar totalesV2() */
                    return [$a, $b, $pdo, $sql];
                }
            }
            PHP;

        $file = (new PhpAstCodeAnalyzer())->analyze('app/Models/Factura.php', $code);
        $kinds = array_map(static fn ($a): string => $a->kind->value . '@' . $a->line, $file->dataAccesses);

        expect($file->types[0]->tableName)->toBe('facturas_emitidas')
            ->and($kinds)->toBe(['db-facade@15', 'db-facade@16', 'pdo@17', 'sql-directo@18', 'schema@19'])
            ->and($file->tablesDefined)->toBe(['auditoria'])
            ->and($file->tablesReferenced)->toBe(['clientes', 'facturas_emitidas'])
            ->and($file->dialectHints)->toBe(['postgresql'])
            ->and(array_map(static fn ($m): string => $m->type->value . '@' . $m->line, $file->markers))
            ->toBe(['TODO@12', '@deprecated@20'])
            ->and($file->dataAccesses[0]->kind)->toBe(DataAccessKind::DbFacade);
    });

    it('reconoce rutas de Laravel con prefijos, grupos y recursos', function (): void {
        $code = <<<'PHP'
            <?php
            use App\Http\Controllers\RespelController;
            use App\Http\Controllers\SedeController;
            use Illuminate\Support\Facades\Route;

            Route::get('/salud', fn () => 'ok');
            Route::prefix('respel')->middleware('auth')->group(function () {
                Route::get('/', [RespelController::class, 'index'])->name('respel.index');
                Route::post('/{id}', [RespelController::class, 'store']);
                Route::group(['prefix' => 'admin'], function () {
                    Route::delete('/{id}', 'RespelController@destroy');
                });
            });
            Route::apiResource('sedes', SedeController::class);
            Route::match(['get', 'post'], '/buscar', [RespelController::class, 'buscar']);
            Route::get('/invocable', RespelController::class);
            PHP;

        $file = (new PhpAstCodeAnalyzer())->analyze('routes/api.php', $code);

        expect(
            array_map(
                static fn ($r): string => $r->label() . ' '
                    . ($r->controllerShortName() ?? '-') . '@' . ($r->action ?? '-'),
                $file->routes,
            ),
        )->toBe([
            'GET /api/salud -@-',
            'GET /api/respel RespelController@index',
            'POST /api/respel/{id} RespelController@store',
            'DELETE /api/respel/admin/{id} RespelController@destroy',
            'RESOURCE /api/sedes SedeController@-',
            'GET|POST /api/buscar RespelController@buscar',
            'GET /api/invocable RespelController@__invoke',
        ]);
    });

    it('reconoce rutas de Symfony declaradas con atributos', function (): void {
        $code = <<<'PHP'
            <?php
            namespace App\Controller;

            use Symfony\Component\Routing\Attribute\Route;

            #[Route('/api/pagos')]
            final class PagoController
            {
                #[Route('/{id}', name: 'pago_ver', methods: ['GET'])]
                public function ver(int $id): void {}

                #[Route(path: '/', methods: ['POST', 'PUT'])]
                public function guardar(): void {}
            }
            PHP;

        $routes = (new PhpAstCodeAnalyzer())->analyze('src/Controller/PagoController.php', $code)->routes;

        expect(array_map(static fn ($r): string => $r->label() . ' ' . $r->action, $routes))->toBe([
            'GET /api/pagos/{id} ver',
            'POST /api/pagos guardar',
            'PUT /api/pagos guardar',
        ])->and($routes[0]->controller)->toBe('App\\Controller\\PagoController');
    });

    it('analiza vistas Blade con expresiones regulares', function (): void {
        $code = "<h1>{{ \$titulo }}</h1>\n{{-- FIXME: escapar html --}}\n@php \$filas = DB::table('respel')->get(); "
            . "@endphp\n";

        $file = (new PhpAstCodeAnalyzer())->analyze('resources/views/respel/index.blade.php', $code);

        expect($file->markers[0]->type)->toBe(MarkerType::Fixme)
            ->and($file->markers[0]->line)->toBe(2)
            ->and($file->dataAccesses[0]->tables)->toBe(['respel'])
            ->and($file->dataAccesses[0]->line)->toBe(3);
    });

    it('no se rompe con PHP inválido y conserva los marcadores', function (): void {
        $file = (new PhpAstCodeAnalyzer())->analyze('roto.php', "<?php\n// TODO: arreglar\nclass {");

        expect($file->parseError)->not->toBeNull()
            ->and($file->markers)->toHaveCount(1)
            ->and($file->types)->toBe([]);
    });
});
