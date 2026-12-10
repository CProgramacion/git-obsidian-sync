<?php

declare(strict_types=1);

namespace App\Domain\Concept;

use App\Domain\Shared\InvalidValueException;

/**
 * Concepto técnico enlazable en Obsidian. El nombre canónico es la nota destino del [[WikiLink]];
 * los patrones permiten reconocer sinónimos ("arquitectura limpia" -> [[Clean Architecture]]).
 */
final readonly class Concept
{
    /**
     * @param list<string> $patterns fragmentos de regex (insensibles a mayúsculas salvo "(?-i:...)")
     */
    public function __construct(
        public string $name,
        public string $tag,
        private array $patterns,
    ) {
        if (trim($name) === '' || $patterns === []) {
            throw InvalidValueException::because('Un concepto necesita nombre y al menos un patrón.');
        }

        if (preg_match('/^[a-z0-9][a-z0-9\/-]*$/', $tag) !== 1) {
            throw InvalidValueException::because(
                sprintf('La etiqueta "%s" no es una etiqueta válida de Obsidian.', $tag),
            );
        }
    }

    /**
     * Enlace estilo Obsidian. Si el texto visible difiere del nombre canónico se usa un alias.
     */
    public function link(?string $displayText = null, bool $insideTable = false): string
    {
        if ($displayText === null || mb_strtolower($displayText) === mb_strtolower($this->name)) {
            return '[[' . $this->name . ']]';
        }

        return '[[' . $this->name . ($insideTable ? '\\|' : '|') . $displayText . ']]';
    }

    /**
     * Expresión regular completa (con límites de palabra Unicode) para buscar el concepto en un texto.
     */
    public function regex(): string
    {
        return '/(?<![\p{L}\p{N}_])(?:' . implode('|', $this->patterns) . ')(?![\p{L}\p{N}_])/iu';
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
