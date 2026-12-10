<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Port\CommitQuery;
use App\Application\Port\GitRepositoryInterface;
use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use DateTimeImmutable;

/**
 * Repositorio Git en memoria para probar los casos de uso sin procesos externos.
 */
final class InMemoryGitRepository implements GitRepositoryInterface
{
    /** @var list<Commit> */
    private array $commits = [];

    /** @var array<string, array<string, string>> revisión => ruta => contenido */
    private array $trees = [];

    /** @var array<string, string> */
    private array $workingTree = [];

    /** @var list<string> */
    private array $changes = [];

    /** @var list<string> */
    public array $excludes = [];

    /** @var list<CommitQuery> */
    public array $queries = [];

    private int $sequence = 0;

    public function __construct(
        private readonly string $root = '/repos/demo',
        private readonly ?string $branch = 'main',
    ) {
    }

    /**
     * @param list<string> $paths
     */
    public function commit(string $subject, string $date, array $paths, string $author = 'Ana Pérez'): self
    {
        $this->sequence++;
        $this->commits[] = new Commit(
            CommitHash::fromString(str_pad(dechex($this->sequence), 40, 'a', STR_PAD_LEFT)),
            $author,
            strtolower(str_replace(' ', '.', $author)) . '@example.com',
            new DateTimeImmutable($date),
            $subject,
            '',
            array_map(
                static fn (string $path): FileChange => new FileChange($path, ChangeType::Modified, 3, 1),
                $paths,
            ),
        );

        return $this;
    }

    public function file(
        string $path,
        string $contents = '<?php',
        string $revision = 'main',
        bool $inWorkingTree = true,
    ): self {
        $this->trees[$revision][$path] = $contents;
        if ($inWorkingTree) {
            $this->workingTree[$path] = $contents;
        }

        return $this;
    }

    public function workingTreeChange(string $path, string $contents = '<?php'): self
    {
        $this->workingTree[$path] = $contents;
        $this->changes[] = $path;

        return $this;
    }

    public function isRepository(string $path): bool
    {
        return str_starts_with($path, $this->root);
    }

    public function topLevel(string $path): string
    {
        return $this->root;
    }

    public function currentBranch(string $repository): ?string
    {
        return $this->branch;
    }

    public function hasCommits(string $repository): bool
    {
        return $this->commits !== [];
    }

    public function revisionExists(string $repository, string $revision): bool
    {
        return isset($this->trees[$revision]) || $revision === $this->branch;
    }

    public function log(string $repository, CommitQuery $query): array
    {
        $this->queries[] = $query;
        $since = $query->since === null ? null : strtotime($query->since);

        $commits = array_values(array_filter(
            $this->commits,
            static fn (Commit $commit): bool => $since === null || $since === false || $commit->authoredAt()
                ->getTimestamp() >= $since,
        ));

        usort($commits, static fn (Commit $a, Commit $b): int => $b->authoredAt() <=> $a->authoredAt());

        return $commits;
    }

    public function listFiles(string $repository, ?string $revision = null): array
    {
        $files = array_map(
            'strval',
            array_keys($revision === null ? $this->workingTree : ($this->trees[$revision] ?? [])),
        );
        sort($files);

        return $files;
    }

    public function readFile(string $repository, string $path, ?string $revision = null): ?string
    {
        return $revision === null ? ($this->workingTree[$path] ?? null) : ($this->trees[$revision][$path] ?? null);
    }

    public function workingTreeChanges(string $repository): array
    {
        return $this->changes;
    }

    public function addLocalExclude(string $repository, string $pattern): bool
    {
        if (in_array($pattern, $this->excludes, true)) {
            return false;
        }

        $this->excludes[] = $pattern;

        return true;
    }
}
