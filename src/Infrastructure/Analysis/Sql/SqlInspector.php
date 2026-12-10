<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Sql;

/**
 * Reconoce sentencias SQL en texto y extrae tablas y pistas de dialecto mediante expresiones regulares.
 */
final class SqlInspector
{
    private const STATEMENT = '/^\s*(?:\(\s*)?(?:'
        . 'SELECT\s[\s\S]*?\bFROM\s'
        . '|INSERT\s+(?:IGNORE\s+)?INTO\s'
        . '|UPDATE\s+[\w."`\[\]]+\s+SET\s'
        . '|DELETE\s+FROM\s'
        . '|CREATE\s+(?:OR\s+REPLACE\s+)?(?:TEMP(?:ORARY)?\s+)?'
        . '(?:TABLE|VIEW|MATERIALIZED\s+VIEW|UNIQUE\s+INDEX|INDEX)\s'
        . '|ALTER\s+TABLE\s'
        . '|DROP\s+(?:TABLE|VIEW)\s'
        . '|TRUNCATE\s+(?:TABLE\s+)?[\w`"]'
        . '|WITH\s+(?:RECURSIVE\s+)?\w+\s+AS\s*\('
        . '|MERGE\s+INTO\s'
        . ')/i';

    private const TABLE_REFERENCE = '/\b(?:FROM|JOIN|INTO|UPDATE|TRUNCATE(?:\s+TABLE)?|ALTER\s+TABLE'
        . '|DROP\s+TABLE(?:\s+IF\s+EXISTS)?|REFERENCES)'
        . '\s+((?:[`"\[]?[A-Za-z_][\w$]*[`"\]]?\.)?[`"\[]?[A-Za-z_][\w$]*[`"\]]?)/i';

    private const TABLE_DEFINITION = '/\bCREATE\s+(?:OR\s+REPLACE\s+)?(?:TEMP(?:ORARY)?\s+)?'
        . '(?:TABLE|VIEW|MATERIALIZED\s+VIEW)\s+(?:IF\s+NOT\s+EXISTS\s+)?'
        . '((?:[`"\[]?[A-Za-z_][\w$]*[`"\]]?\.)?[`"\[]?[A-Za-z_][\w$]*[`"\]]?)/i';

    private const KEYWORDS = [
        'select', 'lateral', 'only', 'if', 'exists', 'not', 'table', 'set', 'where', 'values', 'as', 'on', 'using',
        'dual', 'unnest', 'generate_series', 'json_table',
    ];

    private const DIALECTS = [
        'postgresql' => '/\b(?:BIGSERIAL|SMALLSERIAL|SERIAL|JSONB|ILIKE|BYTEA|TIMESTAMPTZ|plpgsql'
            . '|gen_random_uuid|uuid_generate_v4)\b|::\s*[a-z]+\b|\bRETURNING\b|\$\$|\bON\s+CONFLICT\b/i',
        'mysql' => '/\bAUTO_INCREMENT\b|\bENGINE\s*=|\bUNSIGNED\b|\bTINYINT\b|\bON\s+DUPLICATE\s+KEY\b'
            . '|`[A-Za-z_]\w*`/i',
        'sqlite' => '/\bAUTOINCREMENT\b|\bPRAGMA\b|\bWITHOUT\s+ROWID\b/i',
        'sqlserver' => '/\bIDENTITY\s*\(|\bNVARCHAR\b|\bTOP\s*\(\s*\d+\s*\)|^\s*GO\s*$/im',
    ];

    public function isStatement(string $text): bool
    {
        return preg_match(self::STATEMENT, $text) === 1;
    }

    /**
     * @return list<string>
     */
    public function referencedTables(string $sql): array
    {
        return $this->capture(self::TABLE_REFERENCE, $sql);
    }

    /**
     * @return list<string>
     */
    public function definedTables(string $sql): array
    {
        return $this->capture(self::TABLE_DEFINITION, $sql);
    }

    /**
     * @return list<string>
     */
    public function dialectHints(string $sql): array
    {
        $hints = [];
        foreach (self::DIALECTS as $dialect => $pattern) {
            if (preg_match($pattern, $sql) === 1) {
                $hints[] = $dialect;
            }
        }

        return $hints;
    }

    public function normalizeTable(string $raw): string
    {
        $parts = explode('.', str_replace(['`', '"', '[', ']'], '', $raw));

        return mb_strtolower(trim((string) end($parts)));
    }

    public function snippet(string $sql, int $length = 70): string
    {
        $collapsed = trim(preg_replace('/\s+/', ' ', $sql) ?? $sql);

        return mb_strlen($collapsed) > $length ? mb_substr($collapsed, 0, $length - 1) . '…' : $collapsed;
    }

    /**
     * @return list<string>
     */
    private function capture(string $pattern, string $sql): array
    {
        if (preg_match_all($pattern, $sql, $matches) < 1) {
            return [];
        }

        $tables = [];
        foreach ($matches[1] as $raw) {
            $table = $this->normalizeTable($raw);
            if ($table !== '' && !in_array($table, self::KEYWORDS, true)) {
                $tables[$table] = true;
            }
        }

        $list = array_map('strval', array_keys($tables));
        sort($list);

        return $list;
    }
}
