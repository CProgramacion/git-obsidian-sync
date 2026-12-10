<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Service\VaultLayout;
use App\Domain\Module\ModuleName;
use App\Domain\Time\DateRange;

describe('VaultLayout', function (): void {
    it('ubica cada nota según la configuración', function (): void {
        $layout = new VaultLayout(ProjectConfig::defaults('/r/mi-app', '/v', 'Mi App: v2'));

        expect($layout->projectFolder())->toBe('Proyectos/Mi App v2')
            ->and($layout->moduleNote(ModuleName::fromString('respel')))->toBe('Proyectos/Mi App v2/Respel.md')
            ->and($layout->indexNote())->toBe('Proyectos/Mi App v2/_Indice.md')
            ->and($layout->reportNote(DateRange::fromStrings('2026-12-07', '2026-12-11', new DateTimeZone('UTC'))))
            ->toBe('Bitacoras/Reporte-2026-12-07.md')
            ->and($layout->processedFolder())->toBe('Notas-Procesadas')
            ->and($layout->inboxFolders())->toBe(['Borradores', 'Inbox'])
            ->and($layout->archiveFolder(new DateTimeImmutable('2026-12-10')))
            ->toBe('.git-obsidian/borradores-originales/2026-12-10')
            ->and($layout->baseFolders())
            ->toContain('Proyectos', 'Bitacoras', 'Borradores', 'Inbox', 'Notas-Procesadas')
            ->and(VaultLayout::linkTarget('Proyectos/a/B.md'))->toBe('Proyectos/a/B');
    });
});
