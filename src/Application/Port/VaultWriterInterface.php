<?php

declare(strict_types=1);

namespace App\Application\Port;

use App\Domain\Note\NoteDocument;
use App\Domain\Note\WriteOutcome;

/**
 * Puerto de escritura en la bóveda de Obsidian.
 */
interface VaultWriterInterface
{
    /**
     * Crea o actualiza una nota de forma idempotente: solo se reemplazan las secciones
     * AUTO-GENERATED indicadas y las claves de frontmatter gestionadas.
     */
    public function writeNote(string $vault, NoteDocument $note): WriteOutcome;

    /**
     * Crea una nota nueva; si la ruta ya existe añade un sufijo " (2)", " (3)"...
     *
     * @param array<string, mixed> $frontmatter
     * @return string ruta relativa final
     */
    public function createNote(string $vault, string $path, array $frontmatter, string $body): string;

    /**
     * @return string ruta relativa final (con sufijo si el destino ya existía)
     */
    public function moveNote(string $vault, string $from, string $to): string;

    /**
     * @return bool true si la carpeta no existía y se ha creado
     */
    public function ensureFolder(string $vault, string $folder): bool;
}
