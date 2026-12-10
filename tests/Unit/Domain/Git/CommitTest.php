<?php

declare(strict_types=1);

use App\Domain\Git\ChangeCategory;
use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use App\Domain\Shared\InvalidValueException;

describe('Commit', function (): void {
    it('expone sus datos, rutas y estadísticas', function (): void {
        $commit = new Commit(
            CommitHash::fromString('abcdef1234'),
            'Ana Pérez',
            'ana@example.com',
            new DateTimeImmutable('2026-12-07T10:00:00+00:00'),
            'feat(respel): agrega registro',
            'cuerpo',
            [
                new FileChange('app/A.php', ChangeType::Added, 10, 0),
                new FileChange('app/B.php', ChangeType::Modified, 3, 2),
                new FileChange('app/A.php', ChangeType::Modified, null, null),
            ],
        );

        expect($commit->paths())->toBe(['app/A.php', 'app/B.php'])
            ->and($commit->totalAdditions())->toBe(13)
            ->and($commit->totalDeletions())->toBe(2)
            ->and($commit->category())->toBe(ChangeCategory::Feature)
            ->and($commit->isAuthoredBy('ANA'))->toBeTrue()
            ->and($commit->isAuthoredBy('example.com'))->toBeTrue()
            ->and($commit->isAuthoredBy('luis'))->toBeFalse()
            ->and($commit->equals($commit))->toBeTrue();
    });

    it('normaliza las rutas de archivos', function (): void {
        expect((new FileChange('.\\app\\Http\\X.php', ChangeType::Modified))->path)->toBe('app/Http/X.php')
            ->and(ChangeType::fromStatus('R100'))->toBe(ChangeType::Renamed)
            ->and(ChangeType::fromStatus('?'))->toBe(ChangeType::Unknown)
            ->and((new FileChange('a.php', ChangeType::Deleted))->isDeletion())->toBeTrue();
    });

    it('rechaza rutas vacías', function (): void {
        new FileChange('  ', ChangeType::Added);
    })->throws(InvalidValueException::class);
});
