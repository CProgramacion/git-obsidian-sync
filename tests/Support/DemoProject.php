<?php

declare(strict_types=1);

namespace Tests\Support;

use DateInterval;
use DateTimeImmutable;

/**
 * Proyecto de demostración realista: un monolito modular de Laravel (módulos Respel y Usuarios),
 * un frontend en React/TypeScript y scripts SQL de PostgreSQL, con commits repartidos entre la
 * semana actual y semanas anteriores.
 */
final class DemoProject
{
    public const RESPEL_CONTROLLER = 'app/Modules/Respel/Http/RespelController.php';
    public const RESPEL_ENTITY = 'app/Modules/Respel/Domain/Residuo.php';

    private function __construct()
    {
    }

    /**
     * Lunes de la semana actual a las 00:00 en la zona horaria por defecto.
     */
    public static function currentMonday(): DateTimeImmutable
    {
        $today = new DateTimeImmutable('today');

        return $today->sub(new DateInterval(sprintf('P%dD', (int) $today->format('N') - 1)));
    }

    public static function build(?DateTimeImmutable $monday = null): GitFixtureBuilder
    {
        $monday ??= self::currentMonday();
        $at = static fn (int $days, string $time): DateTimeImmutable => $monday
            ->add(new DateInterval(sprintf('P%dD', $days)))
            ->setTime(...array_map('intval', explode(':', $time)));
        $weeksAgo = $monday->sub(new DateInterval('P21D'));

        $git = GitFixtureBuilder::create();

        $git->writeFile('README.md', "# Plataforma ambiental\n\nGestión de sedes, usuarios y residuos.\n")
            ->writeFile('composer.json', "{\n    \"name\": \"demo/plataforma-ambiental\"\n}\n")
            ->writeFile('.gitignore', "/vendor/\n/node_modules/\n")
            ->commit('chore: estructura inicial del proyecto', $weeksAgo->setTime(9, 0));

        $git->writeFile('app/Modules/Usuarios/Http/UsuarioController.php', self::usuarioController(false))
            ->writeFile('app/Modules/Usuarios/Application/CrearUsuarioUseCase.php', self::crearUsuario())
            ->commit(
                'feat(usuarios): crea el registro de usuarios',
                $weeksAgo->add(new DateInterval('P1D'))->setTime(10, 0),
                'Luis Gómez',
                'luis@example.com',
            );

        $git->writeFile('app/Modules/Respel/README.md', self::respelReadme())
            ->writeFile(self::RESPEL_ENTITY, self::residuo(false))
            ->writeFile('app/Modules/Respel/Domain/ResiduoRepositoryInterface.php', self::repositoryInterface())
            ->writeFile('app/Modules/Respel/Application/RegistrarResiduoUseCase.php', self::registrarUseCase())
            ->writeFile('app/Modules/Respel/Infrastructure/PdoResiduoRepository.php', self::pdoRepository())
            ->writeFile('app/Modules/Respel/Database/respel.sql', self::respelSql())
            ->commit('feat(respel): agrega registro de residuos peligrosos', $at(0, '09:30'));

        $git->writeFile(self::RESPEL_CONTROLLER, self::respelController())
            ->writeFile('routes/api.php', self::routes(false))
            ->commit('feat(respel): expone la API de residuos', $at(0, '16:00'));

        $git->writeFile('app/Modules/Respel/Application/ListarResiduosUseCase.php', self::listarUseCase())
            ->writeFile('tests/Unit/ListarResiduosUseCaseTest.php', self::listarTest())
            ->commit('feat: listado de residuos por sede', $at(1, '11:00'));

        $git->writeFile('resources/js/features/respel/RespelList.tsx', self::respelList())
            ->writeFile('resources/js/features/respel/useRegistrarResiduo.ts', self::registrarHook())
            ->commit(
                'Respel: agrega componente de listado en React',
                $at(2, '10:15'),
                'María Torres',
                'maria@example.com',
            );

        $git->writeFile(self::RESPEL_ENTITY, self::residuo(true))
            ->commit('fix(respel): corrige el cálculo del peso total', $at(2, '18:40'));

        $git->writeFile('routes/api.php', self::routes(true))
            ->commit('ajusta rutas de exportación', $at(3, '08:20'));

        $git->writeFile('app/Modules/Usuarios/Http/UsuarioController.php', self::usuarioController(true))
            ->commit(
                'refactor(usuarios): marca el registro legado como obsoleto',
                $at(3, '12:00'),
                'Luis Gómez',
                'luis@example.com',
            );

        $git->appendToFile('README.md', "\n## Módulos\n\n- Respel\n- Usuarios\n")
            ->commit('docs: actualiza el README', $at(3, '17:00'));

        return $git;
    }

    public static function draftWithFlows(): string
    {
        return <<<'MD'
            reunión de arquitectura:

            Hoy revisamos cómo aplicar arquitectura limpia y los principios SOLID en el módulo de pagos con laravel.
            * el frontend en react llama a la API
            + la base de datos es postgres



            Flujo de registro:
            1) El usuario envía el formulario
            2) El controlador valida la petición
            3) El caso de uso registra el pago
            4) El repositorio guarda en PostgreSQL

            Usuario -> Controlador -> Caso de uso -> Repositorio

            Pendientes:
            [ ] revisar POO en las entidades
            [x] documentar el flujo

            ```php
            $pago = $repositorio->buscar($id); // laravel no se enlaza dentro del código
            ```
            MD;
    }

    public static function simpleDraft(): string
    {
        return "---\ntags: [ideas]\ncreated: 2026-11-30\n---\nIdeas sueltas sobre TypeScript y Docker.\n";
    }

    private static function respelReadme(): string
    {
        return <<<'MD'
            # Respel

            Gestión de residuos peligrosos (RESPEL) generados por cada sede: registro, consulta y
            exportación para los reportes ambientales.
            MD;
    }

    private static function residuo(bool $withTotal): string
    {
        $total = $withTotal ? <<<'PHP'

                /**
                 * @param list<self> $residuos
                 */
                public static function pesoTotal(array $residuos): float
                {
                    return array_sum(array_map(static fn (self $residuo): float => $residuo->pesoKg, $residuos));
                }
            PHP : '';

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace App\\Modules\\Respel\\Domain;

            /**
             * Residuo peligroso generado por una sede.
             */
            final class Residuo
            {
                private function __construct(
                    private readonly ?int \$id,
                    private readonly int \$sedeId,
                    private readonly string \$tipo,
                    private readonly float \$pesoKg,
                ) {
                }

                public static function registrar(int \$sedeId, string \$tipo, float \$pesoKg): self
                {
                    if (\$pesoKg <= 0) {
                        throw new \\InvalidArgumentException('El peso debe ser positivo.');
                    }

                    return new self(null, \$sedeId, \$tipo, \$pesoKg);
                }

                public function id(): ?int
                {
                    return \$this->id;
                }

                /**
                 * @return array<string, mixed>
                 */
                public function toArray(): array
                {
                    return [
                        'id' => \$this->id,
                        'sede_id' => \$this->sedeId,
                        'tipo' => \$this->tipo,
                        'peso_kg' => \$this->pesoKg,
                    ];
                }
            {$total}
            }

            PHP;
    }

    private static function repositoryInterface(): string
    {
        return <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Modules\Respel\Domain;

            interface ResiduoRepositoryInterface
            {
                public function guardar(Residuo $residuo): void;

                /**
                 * @return list<Residuo>
                 */
                public function porSede(int $sedeId): array;
            }

            PHP;
    }

    private static function registrarUseCase(): string
    {
        return <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Modules\Respel\Application;

            use App\Modules\Respel\Domain\Residuo;
            use App\Modules\Respel\Domain\ResiduoRepositoryInterface;

            final class RegistrarResiduoUseCase
            {
                public function __construct(private readonly ResiduoRepositoryInterface $residuos)
                {
                }

                public function execute(int $sedeId, string $tipo, float $pesoKg): Residuo
                {
                    // FIXME: validar que la sede tenga licencia ambiental vigente
                    $residuo = Residuo::registrar($sedeId, $tipo, $pesoKg);
                    $this->residuos->guardar($residuo);

                    return $residuo;
                }
            }

            PHP;
    }

    private static function listarUseCase(): string
    {
        return <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Modules\Respel\Application;

            use App\Modules\Respel\Domain\Residuo;
            use App\Modules\Respel\Domain\ResiduoRepositoryInterface;

            /**
             * Lista los residuos registrados por una sede.
             */
            final class ListarResiduosUseCase
            {
                public function __construct(private readonly ResiduoRepositoryInterface $residuos)
                {
                }

                /**
                 * @return list<array<string, mixed>>
                 */
                public function execute(int $sedeId): array
                {
                    return array_map(
                        static fn (Residuo $residuo): array => $residuo->toArray(),
                        $this->residuos->porSede($sedeId),
                    );
                }
            }

            PHP;
    }

    private static function pdoRepository(): string
    {
        return <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Modules\Respel\Infrastructure;

            use App\Modules\Respel\Domain\Residuo;
            use App\Modules\Respel\Domain\ResiduoRepositoryInterface;
            use PDO;

            final class PdoResiduoRepository implements ResiduoRepositoryInterface
            {
                public function __construct(private readonly PDO $pdo)
                {
                }

                public function guardar(Residuo $residuo): void
                {
                    $sql = 'INSERT INTO respel_residuos (sede_id, tipo, peso_kg) VALUES (:sede, :tipo, :peso)';
                    $sentencia = $this->pdo->prepare($sql);
                    $sentencia->execute($residuo->toArray());
                }

                public function porSede(int $sedeId): array
                {
                    $sql = 'SELECT id, sede_id, tipo, peso_kg FROM respel_residuos WHERE sede_id = :sede';
                    $sentencia = $this->pdo->prepare($sql);
                    $sentencia->execute(['sede' => $sedeId]);

                    return [];
                }
            }

            PHP;
    }

    private static function respelController(): string
    {
        $exportLines = '';
        for ($i = 1; $i <= 30; $i++) {
            $exportLines .= sprintf("        \$lineas[] = 'columna_%d';\n", $i);
        }

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace App\\Modules\\Respel\\Http;

            use App\\Modules\\Respel\\Application\\ListarResiduosUseCase;
            use App\\Modules\\Respel\\Application\\RegistrarResiduoUseCase;
            use Illuminate\\Http\\JsonResponse;
            use Illuminate\\Http\\Request;
            use Illuminate\\Support\\Facades\\DB;

            /**
             * Expone la API HTTP para registrar, consultar y exportar residuos peligrosos.
             */
            final class RespelController
            {
                public function __construct(
                    private readonly RegistrarResiduoUseCase \$registrar,
                    private readonly ListarResiduosUseCase \$listar,
                ) {
                }

                public function index(Request \$request): JsonResponse
                {
                    // TODO: paginar el listado por sede
                    return new JsonResponse(\$this->listar->execute((int) \$request->query('sede')));
                }

                public function store(Request \$request): JsonResponse
                {
                    \$residuo = \$this->registrar->execute(
                        (int) \$request->input('sede_id'),
                        (string) \$request->input('tipo'),
                        (float) \$request->input('peso_kg'),
                    );

                    return new JsonResponse(['id' => \$residuo->id()], 201);
                }

                public function exportar(Request \$request): JsonResponse
                {
                    \$filas = DB::table('respel_residuos')->where('sede_id', \$request->query('sede'))->get();
                    \$lineas = [];
            {$exportLines}
                    return new JsonResponse(['filas' => \$filas, 'columnas' => \$lineas]);
                }
            }

            PHP;
    }

    private static function routes(bool $withExport): string
    {
        $export = $withExport ? "\n    Route::get('/exportar', [RespelController::class, 'exportar']);" : '';

        return <<<PHP
            <?php

            use App\\Modules\\Respel\\Http\\RespelController;
            use Illuminate\\Support\\Facades\\Route;

            Route::prefix('respel')->group(function (): void {
                Route::get('/', [RespelController::class, 'index']);
                Route::post('/', [RespelController::class, 'store']);{$export}
            });

            PHP;
    }

    private static function listarTest(): string
    {
        return <<<'PHP'
            <?php

            use App\Modules\Respel\Application\ListarResiduosUseCase;

            it('lista los residuos de una sede', function () {
                expect(ListarResiduosUseCase::class)->toBeString();
            });

            PHP;
    }

    private static function respelSql(): string
    {
        return <<<'SQL'
            -- Esquema del módulo RESPEL (PostgreSQL)
            CREATE TABLE IF NOT EXISTS respel_residuos (
                id BIGSERIAL PRIMARY KEY,
                sede_id INT NOT NULL REFERENCES sedes(id),
                tipo VARCHAR(80) NOT NULL,
                peso_kg NUMERIC(10, 2) NOT NULL,
                metadatos JSONB
            );

            SQL;
    }

    private static function respelList(): string
    {
        return <<<'TSX'
            import { useEffect, useState } from 'react';

            type Residuo = { id: number; tipo: string; peso_kg: number };

            export default function RespelList({ sedeId }: { sedeId: number }) {
                const [residuos, setResiduos] = useState<Residuo[]>([]);

                useEffect(() => {
                    fetch(`/api/respel?sede=${sedeId}`)
                        .then((respuesta) => respuesta.json())
                        .then(setResiduos);
                }, [sedeId]);

                if (residuos.length === 0) {
                    return <p>Sin residuos registrados</p>;
                }

                return (
                    <ul>
                        {residuos.map((residuo) => (
                            <li key={residuo.id}>{residuo.tipo}: {residuo.peso_kg} kg</li>
                        ))}
                    </ul>
                );
            }

            TSX;
    }

    private static function registrarHook(): string
    {
        return <<<'TS'
            export function useRegistrarResiduo() {
                return async (datos: { sede_id: number; tipo: string; peso_kg: number }) => {
                    const respuesta = await fetch('/api/respel', { method: 'POST', body: JSON.stringify(datos) });
                    return respuesta.json();
                };
            }

            TS;
    }

    private static function usuarioController(bool $withLegacy): string
    {
        $legacy = $withLegacy ? <<<'PHP'

                /**
                 * @deprecated usar store() con el nuevo formulario
                 */
                public function registrarLegacy(Request $request): JsonResponse
                {
                    return $this->store($request);
                }
            PHP : '';

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace App\\Modules\\Usuarios\\Http;

            use App\\Modules\\Usuarios\\Application\\CrearUsuarioUseCase;
            use Illuminate\\Http\\JsonResponse;
            use Illuminate\\Http\\Request;

            final class UsuarioController
            {
                public function __construct(private readonly CrearUsuarioUseCase \$crear)
                {
                }

                public function store(Request \$request): JsonResponse
                {
                    return new JsonResponse(\$this->crear->execute((string) \$request->input('email')), 201);
                }
            {$legacy}
            }

            PHP;
    }

    private static function crearUsuario(): string
    {
        return <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Modules\Usuarios\Application;

            final class CrearUsuarioUseCase
            {
                /**
                 * @return array<string, string>
                 */
                public function execute(string $email): array
                {
                    if ($email === '' || !str_contains($email, '@')) {
                        throw new \InvalidArgumentException('Email inválido');
                    }

                    return ['email' => strtolower($email)];
                }
            }

            PHP;
    }
}
