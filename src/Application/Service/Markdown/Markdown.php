<?php

declare(strict_types=1);

namespace App\Application\Service\Markdown;

/**
 * Utilidades para generar Markdown compatible con Obsidian sin romper el formato.
 */
final class Markdown
{
    private function __construct()
    {
    }

    public static function code(string $text): string
    {
        $text = str_replace(["\r", "\n"], ' ', $text);

        return str_contains($text, '`') ? '`` ' . $text . ' ``' : '`' . $text . '`';
    }

    public static function cell(string $text): string
    {
        return str_replace(['|', "\r", "\n"], ['\|', '', ' '], $text);
    }

    /**
     * Neutraliza sintaxis de Obsidian accidental en textos libres (mensajes de commit, comentarios).
     */
    public static function inline(string $text): string
    {
        $text = str_replace(['[[', ']]', "\r", "\n"], ['\[\[', '\]\]', '', ' '], $text);

        return preg_replace('/(^|\s)#(?=[\p{L}_])/u', '$1\\#', $text) ?? $text;
    }

    public static function sentence(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        return preg_match('/[.!?…)]$/u', $text) === 1 ? $text : $text . '.';
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     */
    public static function table(array $headers, array $rows): string
    {
        $lines = [
            '| ' . implode(' | ', array_map(self::cell(...), $headers)) . ' |',
            '| ' . implode(' | ', array_fill(0, count($headers), '---')) . ' |',
        ];

        foreach ($rows as $row) {
            $lines[] = '| ' . implode(' | ', array_map(self::cell(...), $row)) . ' |';
        }

        return implode("\n", $lines);
    }

    /**
     * Callout de Obsidian ("> [!info] Título").
     *
     * @param list<string> $lines
     */
    public static function callout(string $type, string $title, array $lines): string
    {
        $output = ['> [!' . $type . '] ' . $title];
        foreach ($lines as $line) {
            $output[] = $line === '' ? '>' : '> ' . $line;
        }

        return implode("\n", $output);
    }
}
