<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis;

use App\Domain\Code\CodeMarker;
use App\Domain\Code\MarkerType;

/**
 * Extrae TODO, FIXME, HACK, XXX y @deprecated de un comentario (en mayúsculas, para no confundir
 * el "todo" del español con un marcador).
 */
final class MarkerExtractor
{
    /**
     * @return list<CodeMarker>
     */
    public function fromComment(string $comment, int $startLine): array
    {
        $markers = [];

        foreach (explode("\n", str_replace("\r\n", "\n", $comment)) as $offset => $line) {
            $clean = preg_replace('#^\s*(?:/\*\*?|\*/|\*|//+|\#|--|<!--|\{\{--)?\s*#', '', $line) ?? $line;
            $clean = preg_replace('#\s*(?:\*/|-->|--\}\})\s*$#', '', $clean) ?? $clean;

            if (preg_match(MarkerType::pattern(), $clean, $match) !== 1) {
                continue;
            }

            $type = MarkerType::fromToken($match['marker']);
            if ($type !== null) {
                $markers[] = new CodeMarker($type, $startLine + $offset, trim($match['text']));
            }
        }

        return $markers;
    }
}
