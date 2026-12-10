<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Git\Commit;

/**
 * Puerto de acceso de solo lectura a un repositorio Git.
 */
interface GitRepositoryInterface
{
    public function isRepository(string $path): bool;

    /**
     * Raíz del repositorio que contiene la ruta indicada.
     */
    public function topLevel(string $path): string;

    /**
     * Rama actual, o null si HEAD está desacoplado o el repositorio no tiene commits.
     */
    public function currentBranch(string $repository): ?string;

    public function hasCommits(string $repository): bool;

    public function revisionExists(string $repository, string $revision): bool;

    /**
     * @return list<Commit>
     */
    public function log(string $repository, CommitQuery $query): array;

    /**
     * Archivos de una revisión, o del árbol de trabajo (rastreados y no ignorados) si es null.
     *
     * @return list<string>
     */
    public function listFiles(string $repository, ?string $revision = null): array;

    /**
     * Contenido de un archivo en una revisión, o en el árbol de trabajo si es null.
     */
    public function readFile(string $repository, string $path, ?string $revision = null): ?string;

    /**
     * Archivos modificados respecto a HEAD (preparados o no) y archivos nuevos sin rastrear.
     *
     * @return list<string>
     */
    public function workingTreeChanges(string $repository): array;

    /**
     * Añade un patrón a .git/info/exclude (ignorado local, nunca se versiona).
     */
    public function addLocalExclude(string $repository, string $pattern): bool;
}
