<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis;

use App\Application\Port\CodeAnalyzerInterface;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Infrastructure\Analysis\Sql\SqlInspector;

/**
 * Analizador de scripts .sql basado en expresiones regulares: tablas, rutinas, dialecto y marcadores.
 */
final readonly class SqlRegexAnalyzer implements CodeAnalyzerInterface
{
    public function __construct(
        private SqlInspector $sql = new SqlInspector(),
        private MarkerExtractor $markers = new MarkerExtractor(),
    ) {
    }

    public function supports(string $path): bool
    {
        return str_ends_with(strtolower($path), '.sql');
    }

    public function analyze(string $path, string $contents): FileAnalysis
    {
        $text = str_replace("\r\n", "\n", $contents);
        $markers = [];

        $code = preg_replace_callback(
            '/--[^\n]*|\/\*[\s\S]*?\*\//',
            function (array $match) use ($text, &$markers): string {
                [$comment, $offset] = $match[0];
                $line = substr_count($text, "\n", 0, (int) $offset) + 1;
                $markers = [...$markers, ...$this->markers->fromComment($comment, $line)];

                return preg_replace('/[^\n]/', ' ', $comment) ?? '';
            },
            $text,
            -1,
            $count,
            PREG_OFFSET_CAPTURE,
        ) ?? $text;

        $defined = $this->sql->definedTables($code);
        $referenced = array_values(array_diff($this->sql->referencedTables($code), $defined));

        return new FileAnalysis(
            $path,
            Language::Sql,
            functions: $this->routines($code),
            markers: $markers,
            tablesDefined: $defined,
            tablesReferenced: $referenced,
            dialectHints: $this->sql->dialectHints($code),
            linesOfCode: substr_count($text, "\n") + 1,
        );
    }

    /**
     * @return list<FunctionInfo>
     */
    private function routines(string $code): array
    {
        $pattern = '/\bCREATE\s+(?:OR\s+REPLACE\s+)?(FUNCTION|PROCEDURE|TRIGGER)\s+'
            . '((?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?\w+[`"\]]?)/i';
        if (preg_match_all($pattern, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $routines = [];
        foreach ($matches as $match) {
            $offset = $match[0][1];
            $start = substr_count($code, "\n", 0, $offset) + 1;
            $end = $start + substr_count($this->statementBody($code, $offset), "\n");

            $routines[] = new FunctionInfo(
                $this->sql->normalizeTable($match[2][0]),
                startLine: $start,
                endLine: max($start, $end),
                summary: strtolower($match[1][0]) === 'trigger' ? 'Disparador de base de datos.' : null,
            );
        }

        return $routines;
    }

    private function statementBody(string $code, int $offset): string
    {
        $rest = substr($code, $offset);
        $dollar = strpos($rest, '$$');
        $semicolon = strpos($rest, ';');

        if ($dollar !== false && ($semicolon === false || $dollar < $semicolon)) {
            $closing = strpos($rest, '$$', $dollar + 2);
            if ($closing !== false) {
                $after = strpos($rest, ';', $closing);

                return substr($rest, 0, $after === false ? null : $after + 1);
            }
        }

        return $semicolon === false ? $rest : substr($rest, 0, $semicolon + 1);
    }
}
