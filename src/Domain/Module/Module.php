<?php

declare(strict_types=1);

namespace App\Domain\Module;

use App\Domain\Git\Commit;
use DateTimeImmutable;

/**
 * Entidad Módulo: agrupa los commits y archivos que pertenecen a una misma feature.
 */
final class Module
{
    /** @var array<string, Commit> */
    private array $commits = [];

    /** @var array<string, true> */
    private array $paths = [];

    /** @var array<string, true> */
    private array $roots = [];

    public function __construct(private readonly ModuleName $name)
    {
    }

    public function name(): ModuleName
    {
        return $this->name;
    }

    public function recordCommit(Commit $commit): void
    {
        $this->commits[$commit->hash()->value()] = $commit;
    }

    public function attachPath(string $path): void
    {
        $this->paths[$path] = true;
    }

    public function attachRoot(string $directory): void
    {
        $directory = trim($directory, '/');
        if ($directory !== '') {
            $this->roots[$directory] = true;
        }
    }

    /**
     * Commits del módulo, del más reciente al más antiguo.
     *
     * @return list<Commit>
     */
    public function commits(): array
    {
        $commits = array_values($this->commits);
        usort(
            $commits,
            static fn (Commit $a, Commit $b): int => [$b->authoredAt(), $b->hash()->value()]
                <=> [$a->authoredAt(), $a->hash()->value()],
        );

        return $commits;
    }

    public function commitCount(): int
    {
        return count($this->commits);
    }

    public function hasCommit(Commit $commit): bool
    {
        return isset($this->commits[$commit->hash()->value()]);
    }

    public function lastActivity(): ?DateTimeImmutable
    {
        $commits = $this->commits();

        return $commits === [] ? null : $commits[0]->authoredAt();
    }

    public function firstActivity(): ?DateTimeImmutable
    {
        $commits = $this->commits();
        $last = end($commits);

        return $last === false ? null : $last->authoredAt();
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        $paths = array_map('strval', array_keys($this->paths));
        sort($paths);

        return $paths;
    }

    /**
     * @return list<string>
     */
    public function roots(): array
    {
        $roots = array_map('strval', array_keys($this->roots));
        sort($roots);

        return $roots;
    }

    public function owns(string $path): bool
    {
        if (isset($this->paths[$path])) {
            return true;
        }

        foreach (array_keys($this->roots) as $root) {
            if (str_starts_with($path, $root . '/')) {
                return true;
            }
        }

        return false;
    }

    public function status(DateTimeImmutable $now): ModuleStatus
    {
        return ModuleStatus::fromLastActivity($this->lastActivity(), $now);
    }
}
