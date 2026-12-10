<?php

declare(strict_types=1);

use App\Domain\Git\ChangeCategory;
use App\Domain\Git\ConventionalCommit;

describe('ConventionalCommit', function (): void {
    it('interpreta tipo, scopes, ruptura y descripción', function (): void {
        $commit = ConventionalCommit::parse('feat(respel, usuarios)!: agrega registro');

        expect($commit->type)->toBe('feat')
            ->and($commit->scopes)->toBe(['respel', 'usuarios'])
            ->and($commit->breaking)->toBeTrue()
            ->and($commit->description)->toBe('agrega registro')
            ->and($commit->isConventional())->toBeTrue()
            ->and($commit->category())->toBe(ChangeCategory::Feature)
            ->and($commit->moduleHints())->toBe(['respel', 'usuarios']);
    });

    it('detecta BREAKING CHANGE en el cuerpo', function (): void {
        expect(
            ConventionalCommit::parse('fix: algo', "detalle\n\nBREAKING CHANGE: cambia la API")->breaking,
        )->toBeTrue();
    });

    it('trata "Modulo: mensaje" como pista de módulo, no como tipo', function (): void {
        $commit = ConventionalCommit::parse('Respel: corrige el cálculo');

        expect($commit->type)->toBeNull()
            ->and($commit->prefix)->toBe('Respel')
            ->and($commit->description)->toBe('corrige el cálculo')
            ->and($commit->moduleHints())->toBe(['Respel'])
            ->and($commit->category())->toBe(ChangeCategory::Fix);
    });

    it('no confunde URLs ni mensajes libres con prefijos', function (string $subject): void {
        $commit = ConventionalCommit::parse($subject);

        expect($commit->type)->toBeNull()
            ->and($commit->prefix)->toBeNull()
            ->and($commit->description)->toBe($subject);
    })->with(['https://example.com caído', 'Merge branch main', 'Respel(api): algo']);

    it('reconoce commits sin valor informativo', function (string $subject, bool $noise): void {
        expect(ConventionalCommit::parse($subject)->isNoise())->toBe($noise);
    })->with([
        ['wip', true],
        ['fixup! feat: algo', true],
        ['typo', true],
        ['wip: pruebas', true],
        ['feat: agrega exportación', false],
    ]);
});
