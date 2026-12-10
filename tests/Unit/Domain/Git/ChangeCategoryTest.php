<?php

declare(strict_types=1);

use App\Domain\Git\ChangeCategory;

describe('ChangeCategory', function (): void {
    it('traduce tipos de Conventional Commits', function (?string $type, ChangeCategory $expected): void {
        expect(ChangeCategory::fromType($type))->toBe($expected);
    })->with([
        ['feat', ChangeCategory::Feature],
        ['FIX', ChangeCategory::Fix],
        ['hotfix', ChangeCategory::Fix],
        ['ci', ChangeCategory::Build],
        ['perf', ChangeCategory::Performance],
        ['desconocido', ChangeCategory::Other],
        [null, ChangeCategory::Other],
    ]);

    it('infiere la categoría de mensajes libres en español e inglés', function (
        string $message,
        ChangeCategory $expected,
    ): void {
        expect(ChangeCategory::infer($message))->toBe($expected);
    })->with([
        ['Corrige el cálculo de impuestos', ChangeCategory::Fix],
        ['Añade exportación a Excel', ChangeCategory::Feature],
        ['add login page', ChangeCategory::Feature],
        ['Refactoriza el servicio de pagos', ChangeCategory::Refactor],
        ['ajusta rutas de exportación', ChangeCategory::Refactor],
        ['Actualiza dependencias', ChangeCategory::Chore],
        ['Documenta la API', ChangeCategory::Docs],
        ['Revert "feat: x"', ChangeCategory::Revert],
        ['cosas varias', ChangeCategory::Other],
    ]);

    it('expone etiquetas no técnicas y grupos de resumen', function (): void {
        expect(ChangeCategory::Feature->label())->toBe('Nueva funcionalidad')
            ->and(ChangeCategory::Fix->group())->toBe('correcciones')
            ->and(ChangeCategory::Refactor->group())->toBe('mejoras')
            ->and(ChangeCategory::Feature->priority())->toBeLessThan(ChangeCategory::Chore->priority());
    });
});
