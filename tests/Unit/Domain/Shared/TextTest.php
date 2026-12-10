<?php

declare(strict_types=1);

use App\Domain\Shared\Text;

describe('Text', function (): void {
    it('separa identificadores en palabras', function (string $identifier, array $words): void {
        expect(Text::words($identifier))->toBe($words);
    })->with([
        'CamelCase' => ['RegistrarResiduoUseCase', ['Registrar', 'Residuo', 'Use', 'Case']],
        'acrónimo' => ['HTTPClientFactory', ['HTTP', 'Client', 'Factory']],
        'snake_case' => ['user_profile_id', ['user', 'profile', 'id']],
        'kebab-case' => ['gestion-usuarios', ['gestion', 'usuarios']],
        'acentos' => ['GestiónUsuarios', ['Gestión', 'Usuarios']],
        'vacío' => ['---', []],
    ]);

    it('humaniza identificadores conservando acrónimos', function (): void {
        expect(Text::humanize('RegistrarResiduoUseCase'))->toBe('Registrar residuo use case')
            ->and(Text::humanize('APIClient'))->toBe('API client');
    });

    it('genera slugs y claves sin acentos', function (): void {
        expect(Text::slug('Módulo de Pagos #1'))->toBe('modulo-de-pagos-1')
            ->and(Text::key('Gestión-Usuarios'))->toBe('gestionusuarios');
    });

    it('une listas en español', function (): void {
        expect(Text::joinList([]))->toBe('')
            ->and(Text::joinList(['a']))->toBe('a')
            ->and(Text::joinList(['a', 'b']))->toBe('a y b')
            ->and(Text::joinList(['a', 'b', 'c']))->toBe('a, b y c');
    });

    it('trunca con elipsis y respeta textos cortos', function (): void {
        expect(Text::truncate('abcdefghij', 5))->toBe('abcd…')
            ->and(Text::truncate('abc', 5))->toBe('abc');
    });

    it('calcula hashes cortos deterministas', function (): void {
        expect(Text::shortHash('x', 8))->toHaveLength(8)
            ->and(Text::shortHash('x'))->toBe(Text::shortHash('x'))
            ->and(Text::shortHash('x'))->not->toBe(Text::shortHash('y'));
    });

    it('pone mayúscula inicial en multibyte', function (): void {
        expect(Text::ucfirst('ñandú'))->toBe('Ñandú')
            ->and(Text::lcfirst('Ñandú'))->toBe('ñandú')
            ->and(Text::ucfirst(''))->toBe('');
    });
});
