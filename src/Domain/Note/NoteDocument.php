<?php

declare(strict_types=1);

namespace App\Domain\Note;

use App\Domain\Shared\InvalidValueException;

/**
 * Nota de Obsidian a escribir: frontmatter gestionado + secciones auto-generadas.
 *
 * Al actualizar una nota existente solo cambian las claves de frontmatter gestionadas y las
 * secciones indicadas; el resto (notas manuales, otras secciones, claves añadidas a mano) se respeta.
 */
final readonly class NoteDocument
{
    public const DEFAULT_MANUAL_TEMPLATE = "## Notas manuales\n\n"
        . "> Todo lo que escribas fuera de los bloques AUTO-GENERATED se conserva en cada sincronización.\n";

    /**
     * @param array<string, mixed> $frontmatter claves gestionadas por la herramienta
     * @param list<AutoSection> $sections
     * @param list<string> $volatileKeys claves que no cuentan como cambio (p. ej. last_sync)
     * @param list<string> $mergeableKeys claves de lista que se fusionan con los valores del usuario
     */
    public function __construct(
        public string $path,
        public string $title,
        public array $frontmatter,
        public array $sections,
        public string $manualTemplate = self::DEFAULT_MANUAL_TEMPLATE,
        public array $volatileKeys = [],
        public array $mergeableKeys = ['tags', 'aliases'],
    ) {
        NotePath::assertSafe($path);

        if (!str_ends_with(strtolower($path), '.md')) {
            throw InvalidValueException::because(sprintf('La nota "%s" debe tener extensión .md.', $path));
        }

        if (trim($title) === '') {
            throw InvalidValueException::because('Una nota necesita un título.');
        }

        $keys = array_map(static fn (AutoSection $section): string => $section->key, $sections);
        if (count($keys) !== count(array_unique($keys))) {
            throw InvalidValueException::because(
                'Las secciones auto-generadas de una nota deben tener claves únicas.',
            );
        }
    }

    public function section(string $key): ?AutoSection
    {
        foreach ($this->sections as $section) {
            if ($section->key === $key) {
                return $section;
            }
        }

        return null;
    }
}
