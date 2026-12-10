<?php

declare(strict_types=1);

use App\Domain\Git\ChangeType;
use App\Infrastructure\Git\GitLogParser;

describe('GitLogParser', function (): void {
    it('interpreta registros, cuerpos multilínea, rutas con espacios y estadísticas', function (): void {
        $header = static fn (
            string $hash,
            string $subject,
            string $body,
        ): string => "\x1e{$hash}\x1fAna Pérez\x1fana@example.com\x1f2026-12-07T10:00:00+00:00"
            . "\x1f{$subject}\x1f{$body}\x1f\0\n";

        $output = $header('a' . str_repeat('1', 39), 'feat(respel): ñandú', "línea 1\nlínea 2\n")
            . ":100644 100644 111 222 M\0app/Mód/ñandú file.php\0:000000 100644 000 333 A\0docs/nuevo.md\0"
            . "1\t0\tapp/Mód/ñandú file.php\0" . "-\t-\tdocs/nuevo.md\0"
            . $header('b' . str_repeat('2', 39), 'chore: vacío', '');

        $commits = (new GitLogParser())->parse($output);

        expect($commits)->toHaveCount(2)
            ->and($commits[0]->subject())->toBe('feat(respel): ñandú')
            ->and($commits[0]->body())->toBe("línea 1\nlínea 2")
            ->and($commits[0]->authorName())->toBe('Ana Pérez')
            ->and($commits[0]->paths())->toBe(['app/Mód/ñandú file.php', 'docs/nuevo.md'])
            ->and($commits[0]->changes()[0]->type)->toBe(ChangeType::Modified)
            ->and($commits[0]->changes()[0]->additions)->toBe(1)
            ->and($commits[0]->changes()[1]->additions)->toBeNull()
            ->and($commits[1]->changes())->toBe([]);
    });

    it('descarta registros corruptos sin abortar', function (): void {
        $output = "\x1enohash\x1fA\x1fa@x\x1f2026-12-07T10:00:00+00:00\x1fs\x1f\x1f\0" . "\x1eincompleto";

        expect((new GitLogParser())->parse($output))->toBe([])
            ->and((new GitLogParser())->parse(''))->toBe([]);
    });
});
