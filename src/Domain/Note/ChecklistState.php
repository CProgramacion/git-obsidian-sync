<?php

declare(strict_types=1);

namespace App\Domain\Note;

/**
 * Lee qué tareas de un checklist marcó el usuario en Obsidian, identificadas por su ID de bloque
 * ("- [x] ... ^debt-1a2b3c4d"), para conservar ese estado al regenerar la lista.
 */
final class ChecklistState
{
    private function __construct()
    {
    }

    /**
     * @return list<string> IDs de bloque marcados como hechos
     */
    public static function checkedBlockIds(string $markdown, string $prefix = 'debt-'): array
    {
        $pattern = '/^\s*[-*+]\s+\[[xX]\]\s.*\^(' . preg_quote($prefix, '/') . '[A-Za-z0-9-]+)\s*$/m';

        if (preg_match_all($pattern, $markdown, $matches) < 1) {
            return [];
        }

        return array_values(array_unique($matches[1]));
    }
}
