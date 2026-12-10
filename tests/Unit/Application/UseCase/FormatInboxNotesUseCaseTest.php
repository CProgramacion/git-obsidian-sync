<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Config\ProjectContext;
use App\Application\Dto\InboxItemResult;
use App\Application\Dto\InboxRequest;
use App\Application\UseCase\FormatInboxNotesUseCase;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryVault;

function inboxContext(): ProjectContext
{
    return new ProjectContext('', '/boveda', ProjectConfig::defaults('/boveda', '/boveda'), false);
}

describe('FormatInboxNotesUseCase', function (): void {
    it('procesa Borradores/ e Inbox/, crea notas procesadas y archiva los originales', function (): void {
        $vault = (new InMemoryVault())
            ->seed('Borradores/reunion.md', "Reunión\n\nHablamos de SOLID y react.")
            ->seed('Inbox/idea.md', 'Usuario -> API -> Base de datos', ['tags' => ['idea']])
            ->seed('Inbox/vacia.md', "   \n")
            ->seed('Otra/no-procesar.md', 'x');

        $result = (new FormatInboxNotesUseCase($vault, $vault, FixedClock::at('2026-12-10T09:00:00+00:00')))
            ->execute(new InboxRequest(inboxContext()));

        expect($result->scannedFolders)->toBe(['Borradores', 'Inbox'])
            ->and($result->processedCount())->toBe(2)
            ->and(array_map(static fn (InboxItemResult $i): string => $i->status, $result->items))
            ->toBe(['procesada', 'procesada', 'omitida'])
            ->and($result->items[0]->target)->toBe('Notas-Procesadas/Reunión.md')
            ->and($result->items[0]->concepts)->toBe(['SOLID', 'React'])
            ->and($result->items[1]->diagrams)->toBe(1)
            ->and($vault->moves)->toBe([
                'Borradores/reunion.md' => '.git-obsidian/borradores-originales/2026-12-10/reunion.md',
                'Inbox/idea.md' => '.git-obsidian/borradores-originales/2026-12-10/idea.md',
            ])
            ->and($vault->notes['Notas-Procesadas/Reunión.md']['body'])
            ->toContain('Hablamos de [[SOLID]] y [[React]].')
            ->and($vault->notes['Notas-Procesadas/Idea.md']['frontmatter']['tags'])->toBe(['idea', 'nota-procesada'])
            ->and(isset($vault->notes['Otra/no-procesar.md']))->toBeTrue();
    });

    it('en modo simulación no escribe ni mueve nada', function (): void {
        $vault = (new InMemoryVault())->seed('Inbox/idea.md', "Idea\n\ncontenido");

        $result = (new FormatInboxNotesUseCase($vault, $vault, FixedClock::at('2026-12-10')))
            ->execute(new InboxRequest(inboxContext(), dryRun: true));

        expect($result->items[0]->status)->toBe(InboxItemResult::PREVIEW)
            ->and($result->items[0]->target)->toBe('Notas-Procesadas/Idea.md')
            ->and($vault->moves)->toBe([])
            ->and(array_keys($vault->notes))->toBe(['Inbox/idea.md']);
    });
});
