<?php

declare(strict_types=1);

use App\Domain\Module\PathFilter;

describe('PathFilter', function (): void {
    it('ignora segmentos, patrones y prefijos de ruta', function (string $path, bool $ignored): void {
        $filter = PathFilter::fromPatterns(['vendor', 'node_modules', '.git', '*.lock', 'bootstrap/cache']);

        expect($filter->isIgnored($path))->toBe($ignored);
    })->with([
        ['vendor/symfony/console/Application.php', true],
        ['packages/x/node_modules/y.js', true],
        ['composer.lock', true],
        ['bootstrap/cache/services.php', true],
        ['bootstrap/app.php', false],
        ['app/Vendors/Proveedor.php', false],
        ['src/Domain/Module.php', false],
    ]);

    it('normaliza y deduplica patrones', function (): void {
        expect(
            PathFilter::fromPatterns(['/vendor/', 'vendor', '', ' node_modules '])->patterns(),
        )->toBe(['vendor', 'node_modules'])
            ->and(PathFilter::none()->isIgnored('vendor/x.php'))->toBeFalse();
    });
});
