<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

/**
 * Formas de nodo de un flowchart de Mermaid.
 */
enum NodeShape
{
    case Rectangle;
    case Rounded;
    case Stadium;
    case Subroutine;
    case Database;
    case Circle;
    case Hexagon;
    case Parallelogram;
    case Rhombus;

    /**
     * Envuelve una etiqueta ya entrecomillada con los delimitadores de la forma.
     */
    public function wrap(string $quotedLabel): string
    {
        return match ($this) {
            self::Rectangle => '[' . $quotedLabel . ']',
            self::Rounded => '(' . $quotedLabel . ')',
            self::Stadium => '([' . $quotedLabel . '])',
            self::Subroutine => '[[' . $quotedLabel . ']]',
            self::Database => '[(' . $quotedLabel . ')]',
            self::Circle => '((' . $quotedLabel . '))',
            self::Hexagon => '{{' . $quotedLabel . '}}',
            self::Parallelogram => '[/' . $quotedLabel . '/]',
            self::Rhombus => '{' . $quotedLabel . '}',
        };
    }
}
