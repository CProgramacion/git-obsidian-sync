<?php

declare(strict_types=1);

use App\Domain\Module\ModulePathRule;
use App\Domain\Shared\InvalidValueException;

describe('ModulePathRule', function (): void {
    it('extrae el módulo y su carpeta raíz', function (
        string $pattern,
        string $path,
        ?string $module,
        ?string $root,
    ): void {
        $rule = ModulePathRule::fromPattern($pattern);

        expect($rule->match($path))->toBe($module)
            ->and($rule->rootFor($path))->toBe($root);
    })->with([
        'laravel modular' => [
            'app/Modules/{module}/**',
            'app/Modules/Respel/Http/X.php',
            'Respel',
            'app/Modules/Respel',
        ],
        'sin comodín final' => ['src/features/{module}', 'src/features/auth/Login.tsx', 'auth', 'src/features/auth'],
        'insensible a mayúsculas' => [
            'app/modules/{module}/**',
            'app/Modules/Respel/X.php',
            'Respel',
            'app/Modules/Respel',
        ],
        'comodín intermedio' => [
            'packages/*/src/{module}/**',
            'packages/core/src/Billing/A.php',
            'Billing',
            'packages/core/src/Billing',
        ],
        'archivo suelto no es módulo' => ['src/features/{module}/**', 'src/features/index.ts', null, null],
        'fuera de la regla' => ['app/Modules/{module}/**', 'routes/api.php', null, null],
        'carpetas ocultas' => ['modules/{module}/**', 'modules/.cache/x.php', null, null],
    ]);

    it('exige exactamente un marcador {module}', function (string $pattern): void {
        ModulePathRule::fromPattern($pattern);
    })->with(['app/Modules/**', 'a/{module}/{module}'])->throws(InvalidValueException::class);
});
