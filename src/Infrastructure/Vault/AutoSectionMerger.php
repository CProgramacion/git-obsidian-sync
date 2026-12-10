<?php

declare(strict_types=1);

namespace App\Infrastructure\Vault;

use App\Domain\Inbox\FenceMap;
use App\Domain\Note\AutoSection;

/**
 * Reemplaza solo los bloques delimitados por <!-- AUTO-GENERATED:START --> / <!-- AUTO-GENERATED:END -->.
 *
 * Cada bloque lleva en su primera línea un identificador (<!-- seccion: clave -->) para que varios
 * comandos (sync, audit, report) puedan mantener secciones distintas de la misma nota. Todo lo que
 * está fuera de los marcadores —las notas manuales del usuario— se conserva byte a byte.
 */
final class AutoSectionMerger
{
    public const START = '<!-- AUTO-GENERATED:START -->';
    public const END = '<!-- AUTO-GENERATED:END -->';

    public function render(AutoSection $section): string
    {
        return self::START . "\n<!-- seccion: " . $section->key . " -->\n" . $section->content . "\n" . self::END;
    }

    /**
     * @param list<AutoSection> $sections
     * @throws MalformedNoteException si los marcadores están desbalanceados
     */
    public function merge(string $body, array $sections): string
    {
        $pending = [];
        foreach ($sections as $section) {
            $pending[$section->key] = $section;
        }

        $blocks = $this->locate($body);
        foreach (array_reverse($blocks) as $block) {
            if ($block['key'] === null || !isset($pending[$block['key']])) {
                continue;
            }

            $body = substr_replace(
                $body,
                $this->render($pending[$block['key']]),
                $block['start'],
                $block['end'] - $block['start'],
            );
            unset($pending[$block['key']]);
        }

        if ($pending === []) {
            return $body;
        }

        $insertion = implode(
            "\n\n",
            array_map(fn (AutoSection $section): string => $this->render($section), array_values($pending)),
        );
        $blocks = $this->locate($body);

        if ($blocks === []) {
            return rtrim($body) . "\n\n" . $insertion . "\n";
        }

        $last = end($blocks);

        return substr($body, 0, $last['end']) . "\n\n" . $insertion . substr($body, $last['end']);
    }

    /**
     * @return list<string> claves de las secciones presentes en el cuerpo
     */
    public function keys(string $body): array
    {
        return array_values(array_filter(array_map(
            static fn (array $block): ?string => $block['key'],
            $this->locate($body),
        )));
    }

    /**
     * @return list<array{start: int, end: int, key: ?string}>
     */
    private function locate(string $body): array
    {
        $lines = explode("\n", $body);
        $kinds = FenceMap::kinds($lines);
        $blocks = [];
        $offset = 0;
        $open = null;

        foreach ($lines as $index => $line) {
            $lineStart = $offset;
            $offset += strlen($line) + 1;

            if ($kinds[$index] !== FenceMap::TEXT) {
                continue;
            }

            $trimmed = trim($line);
            if ($trimmed === self::START) {
                if ($open !== null) {
                    throw new MalformedNoteException('Se encontró un AUTO-GENERATED:START dentro de otro bloque.');
                }

                $key = null;
                if (
                    preg_match(
                        '/^<!-- seccion: ([a-z0-9][a-z0-9-]*) -->$/',
                        trim($lines[$index + 1] ?? ''),
                        $match,
                    ) === 1
                ) {
                    $key = $match[1];
                }

                $open = ['start' => $lineStart, 'key' => $key];
                continue;
            }

            if ($trimmed === self::END) {
                if ($open === null) {
                    throw new MalformedNoteException('Se encontró un AUTO-GENERATED:END sin su START.');
                }

                $blocks[] = ['start' => $open['start'], 'end' => $lineStart + strlen($line), 'key' => $open['key']];
                $open = null;
            }
        }

        if ($open !== null) {
            throw new MalformedNoteException('Falta un AUTO-GENERATED:END.');
        }

        return $blocks;
    }
}
