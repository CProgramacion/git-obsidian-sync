<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Note\ParsedNote;

/**
 * Puerto de lectura de la bóveda de Obsidian.
 */
interface VaultReaderInterface
{
    public function exists(string $vault, string $path): bool;

    public function readNote(string $vault, string $path): ?ParsedNote;

    /**
     * Notas Markdown de una carpeta (sin recorrer subcarpetas), ordenadas por nombre.
     *
     * @return list<string> rutas relativas a la bóveda
     */
    public function listNotes(string $vault, string $folder): array;
}
