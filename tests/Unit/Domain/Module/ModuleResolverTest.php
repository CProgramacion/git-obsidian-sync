<?php

declare(strict_types=1);

use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use App\Domain\Module\ModuleGroupingPolicy;
use App\Domain\Module\ModuleName;
use App\Domain\Module\ModuleResolver;

/**
 * @param list<string> $paths
 */
function commitFor(string $subject, array $paths, string $date = '2026-12-07 10:00', ?string $hash = null): Commit
{
    static $sequence = 0;
    $sequence++;

    return new Commit(
        CommitHash::fromString($hash ?? str_pad(dechex($sequence), 12, '0', STR_PAD_LEFT)),
        'Ana',
        'ana@example.com',
        new DateTimeImmutable($date),
        $subject,
        '',
        array_map(static fn (string $p): FileChange => new FileChange($p, ChangeType::Modified), $paths),
    );
}

describe('ModuleResolver', function (): void {
    it('agrupa por reglas de ruta y registra las carpetas raíz', function (): void {
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([
            commitFor('feat: alta', ['app/Modules/Respel/Http/RespelController.php']),
            commitFor('feat: front', ['src/features/respel/RespelList.tsx']),
            commitFor('feat: usuarios', ['app/Modules/Usuarios/X.php']),
        ]);

        $respel = $grouping->find('respel');

        expect($grouping->names())->toBe(['Respel', 'Usuarios'])
            ->and($respel?->commitCount())->toBe(2)
            ->and($respel?->roots())->toBe(['app/Modules/Respel', 'src/features/respel'])
            ->and($grouping->unassigned())->toBe([]);
    });

    it('usa el scope de Conventional Commits y el prefijo "Modulo:"', function (): void {
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([
            commitFor('feat(facturacion): crea facturas', ['app/Http/Controllers/FacturaController.php']),
            commitFor('Facturacion: corrige totales', ['app/Models/Factura.php']),
            commitFor('chore(deps): actualiza paquetes', ['composer.json']),
        ]);

        $module = $grouping->find('Facturacion');

        expect($grouping->names())->toBe(['Facturacion'])
            ->and($module?->commitCount())->toBe(2)
            ->and($module?->paths())->toBe(['app/Http/Controllers/FacturaController.php', 'app/Models/Factura.php'])
            ->and(count($grouping->unassigned()))->toBe(1);
    });

    it('asigna por co-cambio los commits que tocan archivos ya vinculados', function (): void {
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([
            commitFor(
                'feat(pagos): integra pasarela',
                ['app/Services/Pasarela.php', 'routes/web.php'],
                '2026-12-01 10:00',
            ),
            commitFor('ajusta timeouts', ['app/Services/Pasarela.php'], '2026-12-02 10:00'),
        ]);

        expect($grouping->find('pagos')?->commitCount())->toBe(2)
            ->and($grouping->unassigned())->toBe([]);
    });

    it('asigna por afinidad de nombres de archivo y del mensaje', function (): void {
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([
            commitFor('feat(respel): registro', ['app/Modules/Respel/A.php'], '2026-12-01 10:00'),
            commitFor('agrega vista', ['resources/views/respel/index.blade.php'], '2026-12-02 10:00'),
            commitFor('nuevo controlador', ['app/Http/Controllers/RespelController.php'], '2026-12-03 10:00'),
            commitFor('corrige respel en producción', ['config/app.php'], '2026-12-04 10:00'),
        ]);

        expect($grouping->find('Respel')?->commitCount())->toBe(4);
    });

    it('infiere módulos por estructura de carpetas cuando no hay reglas', function (): void {
        $policy = ModuleGroupingPolicy::fromPatterns([], ['vendor']);
        $grouping = (new ModuleResolver($policy))->group([
            commitFor('cambio', ['src/Domain/Billing/Invoice.php', 'src/Infrastructure/Billing/PdoInvoices.php']),
            commitFor('otro', ['app/Http/Controllers/HomeController.php']),
        ]);

        expect($grouping->names())->toBe(['Billing'])
            ->and($grouping->find('billing')?->roots())->toBe(['src/Domain/Billing', 'src/Infrastructure/Billing'])
            ->and(count($grouping->unassigned()))->toBe(1);
    });

    it('envía lo restante al módulo de respaldo si se configura', function (): void {
        $policy = ModuleGroupingPolicy::fromPatterns([], [], [], false, ModuleName::fromString('General'));
        $grouping = (new ModuleResolver($policy))->group([commitFor('docs: readme', ['README.md'])]);

        expect($grouping->names())->toBe(['General'])
            ->and($grouping->unassigned())->toBe([]);
    });

    it('ignora rutas excluidas (vendor, node_modules...)', function (): void {
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([
            commitFor('actualiza vendor', ['vendor/acme/Modules/Fake/X.php']),
        ]);

        expect($grouping->isEmpty())->toBeTrue()
            ->and(count($grouping->unassigned()))->toBe(1);
    });

    it('marca como transversales los archivos sin mayoría clara', function (): void {
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([
            commitFor('feat(a): x', ['config/shared.php', 'app/Modules/Alfa/X.php'], '2026-12-01'),
            commitFor('feat(b): x', ['config/shared.php', 'app/Modules/Beta/X.php'], '2026-12-02'),
            commitFor('feat(c): x', ['config/shared.php', 'app/Modules/Gamma/X.php'], '2026-12-03'),
        ]);

        expect($grouping->sharedPaths())->toBe(['config/shared.php'])
            ->and($grouping->moduleOfPath('config/shared.php'))->toBeNull();
    });

    it('resuelve el módulo de rutas nuevas sin commits', function (): void {
        $resolver = new ModuleResolver(ModuleGroupingPolicy::defaults());
        $grouping = $resolver->group([commitFor('feat(respel): x', ['app/Modules/Respel/A.php'])]);

        expect($resolver->resolveName('app/Modules/Respel/Nuevo.php', $grouping)?->value())->toBe('Respel')
            ->and($resolver->resolveName('app/Modules/Nuevo/B.php', $grouping)?->value())->toBe('Nuevo')
            ->and($resolver->resolveName('app/Http/Controllers/RespelController.php', $grouping)?->value())
            ->toBe('Respel')
            ->and($resolver->resolveName('README.md', $grouping))->toBeNull();
    });

    it('es determinista sin importar el orden de entrada', function (): void {
        $commits = [
            commitFor('feat(x): a', ['app/Modules/X/A.php'], '2026-12-01'),
            commitFor('b', ['lib/shared.php', 'app/Modules/X/B.php'], '2026-12-02'),
            commitFor('c', ['lib/shared.php'], '2026-12-03'),
        ];
        $resolver = new ModuleResolver(ModuleGroupingPolicy::defaults());

        $a = $resolver->group($commits);
        $b = $resolver->group(array_reverse($commits));

        expect($a->names())->toBe($b->names())
            ->and($a->find('x')?->paths())->toBe($b->find('x')?->paths());
    });
});
