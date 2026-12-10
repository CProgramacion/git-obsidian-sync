<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Lenguaje de un archivo fuente, deducido de su extensión.
 */
enum Language: string
{
    case Php = 'php';
    case TypeScript = 'typescript';
    case JavaScript = 'javascript';
    case Sql = 'sql';
    case Other = 'otro';

    public static function fromPath(string $path): self
    {
        $lower = strtolower($path);

        return match (true) {
            str_ends_with($lower, '.php') => self::Php,
            preg_match('/\.(ts|tsx|mts|cts)$/', $lower) === 1 => self::TypeScript,
            preg_match('/\.(js|jsx|mjs|cjs)$/', $lower) === 1 => self::JavaScript,
            str_ends_with($lower, '.sql') => self::Sql,
            default => self::Other,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Php => 'PHP',
            self::TypeScript => 'TypeScript',
            self::JavaScript => 'JavaScript',
            self::Sql => 'SQL',
            self::Other => 'Otro',
        };
    }

    public function isScript(): bool
    {
        return $this === self::TypeScript || $this === self::JavaScript;
    }
}
