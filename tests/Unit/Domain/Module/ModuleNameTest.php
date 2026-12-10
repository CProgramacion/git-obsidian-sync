<?php

declare(strict_types=1);

use App\Domain\Module\ModuleName;
use App\Domain\Shared\InvalidValueException;

describe('ModuleName', function (): void {
    it('normaliza distintas grafías al mismo módulo', function (string $raw, string $value): void {
        $name = ModuleName::fromString($raw);

        expect($name->value())->toBe($value)
            ->and($name->equals(ModuleName::fromString('Respel')) || $value !== 'Respel')->toBeTrue();
    })->with([
        ['respel', 'Respel'],
        ['Respel', 'Respel'],
        ['RESPEL', 'Respel'],
        ['gestion-usuarios', 'GestionUsuarios'],
        ['user_profile', 'UserProfile'],
        ['API', 'API'],
        ['../etc', 'Etc'],
    ]);

    it('identifica por clave insensible a mayúsculas, acentos y separadores', function (): void {
        $a = ModuleName::fromString('Gestión Usuarios');
        $b = ModuleName::fromString('gestion-usuarios');

        expect($a->key())->toBe('gestionusuarios')
            ->and($a->equals($b))->toBeTrue()
            ->and($a->humanized())->toBe('Gestión Usuarios')
            ->and((string) $b)->toBe('GestionUsuarios');
    });

    it('rechaza nombres vacíos o demasiado largos', function (string $raw): void {
        ModuleName::fromString($raw);
    })->with(['', '---', str_repeat('modulo', 20)])->throws(InvalidValueException::class);
});
