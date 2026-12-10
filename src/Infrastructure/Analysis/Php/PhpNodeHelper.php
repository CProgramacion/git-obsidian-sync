<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Php;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\UnionType;

/**
 * Utilidades puras sobre nodos del AST de nikic/php-parser.
 */
final class PhpNodeHelper
{
    private const SPECIAL_CLASSES = ['self', 'static', 'parent'];

    private function __construct()
    {
    }

    public static function typeToString(?Node $type, bool $short = true): ?string
    {
        return match (true) {
            $type instanceof Identifier => $type->toString(),
            $type instanceof Name => $short ? $type->getLast() : $type->toString(),
            $type instanceof NullableType => '?' . (self::typeToString($type->type, $short) ?? 'mixed'),
            $type instanceof UnionType => implode('|', array_map(
                static fn (Node $part): string => self::typeToString($part, $short) ?? 'mixed',
                $type->types,
            )),
            $type instanceof IntersectionType => implode('&', array_map(
                static fn (Node $part): string => self::typeToString($part, $short) ?? 'mixed',
                $type->types,
            )),
            default => null,
        };
    }

    /**
     * Nombres completos de las clases que aparecen en una declaración de tipo.
     *
     * @return list<string>
     */
    public static function classNames(?Node $type): array
    {
        if ($type instanceof Name) {
            $name = ltrim($type->toString(), '\\');

            return in_array(strtolower($name), self::SPECIAL_CLASSES, true) ? [] : [$name];
        }

        if ($type instanceof NullableType) {
            return self::classNames($type->type);
        }

        if ($type instanceof UnionType || $type instanceof IntersectionType) {
            $names = [];
            foreach ($type->types as $part) {
                foreach (self::classNames($part) as $name) {
                    $names[] = $name;
                }
            }

            return $names;
        }

        return [];
    }

    public static function isSpecialClass(string $name): bool
    {
        return in_array(strtolower($name), self::SPECIAL_CLASSES, true);
    }

    /**
     * Valor literal de una cadena (las partes interpoladas se omiten).
     */
    public static function stringValue(?Node $node): ?string
    {
        if ($node instanceof String_) {
            return $node->value;
        }

        if ($node instanceof InterpolatedString) {
            $value = '';
            foreach ($node->parts as $part) {
                $value .= $part instanceof InterpolatedStringPart ? $part->value : ' ';
            }

            return $value;
        }

        if ($node instanceof Concat) {
            $left = self::stringValue($node->left);
            $right = self::stringValue($node->right);

            return $left === null && $right === null ? null : ($left ?? ' ') . ($right ?? ' ');
        }

        return null;
    }

    /**
     * Primera frase de un docblock (antes de las etiquetas @).
     */
    public static function docSummary(?Doc $doc): ?string
    {
        if ($doc === null) {
            return null;
        }

        $summary = [];
        foreach (preg_split('/\R/', $doc->getText()) ?: [] as $line) {
            $line = preg_replace('#\*/\s*$#', '', $line) ?? $line;
            $line = preg_replace('#^\s*/\*\*#', '', $line) ?? $line;
            $line = trim(preg_replace('#^\s*\*\s?#', '', $line) ?? '');

            if ($line === '') {
                if ($summary !== []) {
                    break;
                }
                continue;
            }

            if (str_starts_with($line, '@')) {
                break;
            }

            $summary[] = $line;
        }

        return $summary === [] ? null : implode(' ', $summary);
    }

    /**
     * @param array<Param> $params
     * @return list<string> fragmentos "Tipo $nombre"
     */
    public static function parameters(array $params): array
    {
        $result = [];

        foreach ($params as $param) {
            $name = $param->var instanceof Variable && is_string($param->var->name) ? '$' . $param->var->name : '$arg';
            $type = self::typeToString($param->type);
            $prefix = ($param->variadic ? '...' : '') . ($param->byRef ? '&' : '');

            $result[] = trim(($type === null ? '' : $type . ' ') . $prefix . $name);
        }

        return $result;
    }
}
