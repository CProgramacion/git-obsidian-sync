<?php

declare(strict_types=1);

use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use App\Domain\Module\Module;
use App\Domain\Module\ModuleName;
use App\Domain\Module\ModuleStatus;

describe('Module', function (): void {
    it('ordena sus commits del más reciente al más antiguo y no los duplica', function (): void {
        $module = new Module(ModuleName::fromString('Respel'));
        $old = new Commit(
            CommitHash::fromString('aaaaaaa'),
            'A',
            'a@x.io',
            new DateTimeImmutable('2026-12-01'),
            'x',
            '',
            [],
        );
        $new = new Commit(
            CommitHash::fromString('bbbbbbb'),
            'A',
            'a@x.io',
            new DateTimeImmutable('2026-12-05'),
            'y',
            '',
            [],
        );

        $module->recordCommit($old);
        $module->recordCommit($new);
        $module->recordCommit($old);

        expect($module->commitCount())->toBe(2)
            ->and($module->commits()[0]->subject())->toBe('y')
            ->and($module->lastActivity()?->format('Y-m-d'))->toBe('2026-12-05')
            ->and($module->firstActivity()?->format('Y-m-d'))->toBe('2026-12-01')
            ->and($module->hasCommit($new))->toBeTrue();
    });

    it('sabe qué rutas le pertenecen por raíz o por atribución', function (): void {
        $module = new Module(ModuleName::fromString('Respel'));
        $module->attachRoot('app/Modules/Respel/');
        $module->attachPath('routes/respel.php');

        expect($module->owns('app/Modules/Respel/X.php'))->toBeTrue()
            ->and($module->owns('routes/respel.php'))->toBeTrue()
            ->and($module->owns('app/Modules/RespelOtro/X.php'))->toBeFalse()
            ->and($module->roots())->toBe(['app/Modules/Respel']);
    });

    it('calcula su estado por la fecha del último commit', function (?string $last, ModuleStatus $status): void {
        $now = new DateTimeImmutable('2026-12-10');

        expect(
            ModuleStatus::fromLastActivity($last === null ? null : new DateTimeImmutable($last), $now),
        )->toBe($status);
    })->with([
        ['2026-12-01', ModuleStatus::Active],
        ['2026-09-01', ModuleStatus::Stable],
        ['2025-01-01', ModuleStatus::Inactive],
        [null, ModuleStatus::Inactive],
    ]);

    it('un módulo sin commits no tiene actividad', function (): void {
        $module = new Module(ModuleName::fromString('Vacio'));

        expect($module->lastActivity())->toBeNull()
            ->and($module->firstActivity())->toBeNull()
            ->and($module->status(new DateTimeImmutable()))->toBe(ModuleStatus::Inactive)
            ->and(ModuleStatus::Active->label())->toContain('Activo');
    });

    it('acepta commits con rutas', function (): void {
        $commit = new Commit(
            CommitHash::fromString('ccccccc'),
            'A',
            'a@x.io',
            new DateTimeImmutable(),
            'z',
            '',
            [new FileChange('a.php', ChangeType::Added)],
        );

        expect($commit->paths())->toBe(['a.php']);
    });
});
