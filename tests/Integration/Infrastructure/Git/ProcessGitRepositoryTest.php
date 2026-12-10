<?php

declare(strict_types=1);

use App\Application\Exception\GitOperationException;
use App\Application\Exception\RepositoryNotFoundException;
use App\Application\Port\CommitQuery;
use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Infrastructure\Git\ProcessGitRepository;
use Tests\Support\GitFixtureBuilder;
use Tests\Support\TemporaryDirectory;

describe('ProcessGitRepository', function (): void {
    it('lee el historial con rutas, tipos de cambio, autoría y fechas', function (): void {
        $fixture = GitFixtureBuilder::create();
        try {
            $fixture->writeFile('app/Módulo/Archivo con espacios.php', "<?php\n")
                ->commit(
                    "feat(respel): primero\n\ncuerpo del commit",
                    new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
                )
                ->writeFile('app/Módulo/Archivo con espacios.php', "<?php\n// cambio\n")
                ->writeFile('README.md', "# x\n")
                ->commit(
                    'docs: segundo',
                    new DateTimeImmutable('2026-12-02T11:30:00+00:00'),
                    'Luis',
                    'luis@example.com',
                );

            $git = new ProcessGitRepository();
            $commits = $git->log($fixture->path(), new CommitQuery());

            expect($commits)->toHaveCount(2)
                ->and($commits[0]->subject())->toBe('docs: segundo')
                ->and($commits[0]->authorName())->toBe('Luis')
                ->and($commits[0]->authoredAt()->format(DATE_ATOM))->toBe('2026-12-02T11:30:00+00:00')
                ->and($commits[1]->body())->toBe('cuerpo del commit')
                ->and($commits[1]->changes()[0]->path)->toBe('app/Módulo/Archivo con espacios.php')
                ->and($commits[1]->changes()[0]->type)->toBe(ChangeType::Added)
                ->and(array_map(static fn ($c): string => $c->path . ':' . $c->type->value, $commits[0]->changes()))
                ->toBe(['README.md:A', 'app/Módulo/Archivo con espacios.php:M'])
                ->and($commits[0]->totalAdditions())->toBe(2)
                ->and($git->log($fixture->path(), new CommitQuery(since: '2026-12-02')))->toHaveCount(1)
                ->and($git->log($fixture->path(), new CommitQuery(maxCount: 1)))->toHaveCount(1);
        } finally {
            $fixture->cleanup();
        }
    });

    it('distingue ramas, revisiones y el árbol de trabajo', function (): void {
        $fixture = GitFixtureBuilder::create();
        try {
            $fixture->writeFile('a.php', "<?php // main\n")
                ->commit('feat: base', new DateTimeImmutable('2026-12-01T10:00:00+00:00'))
                ->branch('feature/pagos')
                ->writeFile('pagos.php', "<?php // rama\n")
                ->commit('feat(pagos): rama', new DateTimeImmutable('2026-12-02T10:00:00+00:00'))
                ->checkout('main');
            $fixture->writeFile('sin-confirmar.php', "<?php\n")->writeFile('a.php', "<?php // editado\n");

            $git = new ProcessGitRepository();
            $repo = $fixture->path();

            expect($git->isRepository($repo))->toBeTrue()
                ->and($git->topLevel($repo . '/'))->toBe(str_replace('\\', '/', (string) realpath($repo)))
                ->and($git->currentBranch($repo))->toBe('main')
                ->and($git->hasCommits($repo))->toBeTrue()
                ->and($git->revisionExists($repo, 'feature/pagos'))->toBeTrue()
                ->and($git->revisionExists($repo, 'no-existe'))->toBeFalse()
                ->and($git->listFiles($repo, 'feature/pagos'))->toBe(['a.php', 'pagos.php'])
                ->and($git->listFiles($repo))->toBe(['a.php', 'sin-confirmar.php'])
                ->and($git->readFile($repo, 'pagos.php', 'feature/pagos'))->toBe("<?php // rama\n")
                ->and($git->readFile($repo, 'a.php'))->toBe("<?php // editado\n")
                ->and($git->readFile($repo, 'a.php', 'main'))->toBe("<?php // main\n")
                ->and($git->readFile($repo, '../fuera.php'))->toBeNull()
                ->and($git->readFile($repo, 'no-existe.php', 'main'))->toBeNull()
                ->and($git->workingTreeChanges($repo))->toBe(['a.php', 'sin-confirmar.php'])
                ->and(
                    array_map(
                        static fn (Commit $c): string => $c->subject(),
                        $git->log($repo, new CommitQuery(allBranches: true)),
                    ),
                )
                ->toBe(['feat(pagos): rama', 'feat: base'])
                ->and($git->log($repo, new CommitQuery(revision: 'feature/pagos')))->toHaveCount(2);
        } finally {
            $fixture->cleanup();
        }
    });

    it('añade el archivo de configuración a .git/info/exclude una sola vez', function (): void {
        $fixture = GitFixtureBuilder::create();
        try {
            $git = new ProcessGitRepository();

            expect($git->addLocalExclude($fixture->path(), '.git-obsidian.json'))->toBeTrue()
                ->and($git->addLocalExclude($fixture->path(), '.git-obsidian.json'))->toBeFalse()
                ->and((string) file_get_contents($fixture->path() . '/.git/info/exclude'))
                ->toContain(".git-obsidian.json\n");
        } finally {
            $fixture->cleanup();
        }
    });

    it('maneja repositorios vacíos y rutas que no son repositorios', function (): void {
        $fixture = GitFixtureBuilder::create();
        $plain = TemporaryDirectory::create();
        try {
            $git = new ProcessGitRepository();
            $fixture->writeFile('nuevo.php', '<?php');

            expect($git->hasCommits($fixture->path()))->toBeFalse()
                ->and($git->currentBranch($fixture->path()))->toBe('main')
                ->and($git->workingTreeChanges($fixture->path()))->toBe(['nuevo.php'])
                ->and($git->isRepository($plain))->toBeFalse()
                ->and($git->isRepository($plain . '/no-existe'))->toBeFalse()
                ->and(fn () => $git->topLevel($plain))->toThrow(RepositoryNotFoundException::class);
        } finally {
            $fixture->cleanup();
            TemporaryDirectory::remove($plain);
        }
    });

    it('impide la inyección de opciones a través de ramas o revisiones', function (string $revision): void {
        $fixture = GitFixtureBuilder::create();
        try {
            $fixture->writeFile('a.php', '<?php')->commit('feat: x');
            (new ProcessGitRepository())->log($fixture->path(), new CommitQuery(revision: $revision));
        } finally {
            $fixture->cleanup();
        }
    })->with(['--output=/tmp/pwned', 'main..otra', 'main;rm -rf', ''])->throws(GitOperationException::class);
});
