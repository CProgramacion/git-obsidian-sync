<?php

declare(strict_types=1);

namespace App\Infrastructure\Vault;

use DateTimeInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Lee y escribe el frontmatter YAML de las notas de Obsidian con symfony/yaml.
 *
 * Las fechas se conservan como texto (2026-12-10) para no convertirlas en marcas de tiempo
 * numéricas al reescribir notas que el usuario editó a mano.
 */
final class FrontmatterCodec
{
    public function split(string $markdown): FrontmatterSplit
    {
        $text = str_replace("\r\n", "\n", $markdown);
        if (str_starts_with($text, "\u{FEFF}")) {
            $text = substr($text, 3);
        }

        $lines = explode("\n", $text);
        if (trim($lines[0]) !== '---') {
            return new FrontmatterSplit(null, $text);
        }

        $count = count($lines);
        for ($i = 1; $i < $count; $i++) {
            $marker = rtrim($lines[$i]);
            if ($marker !== '---' && $marker !== '...') {
                continue;
            }

            $yaml = implode("\n", array_slice($lines, 1, $i - 1));
            $body = implode("\n", array_slice($lines, $i + 1));

            try {
                $data = trim($yaml) === '' ? [] : Yaml::parse($yaml, Yaml::PARSE_DATETIME);
            } catch (ParseException) {
                return new FrontmatterSplit(null, $body, false);
            }

            if (!is_array($data) || ($data !== [] && array_is_list($data))) {
                return new FrontmatterSplit(null, $body, false);
            }

            $normalized = [];
            foreach ($data as $key => $value) {
                $normalized[(string) $key] = $this->normalize($value);
            }

            return new FrontmatterSplit($normalized, $body);
        }

        return new FrontmatterSplit(null, $text);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(array $data): string
    {
        if ($data === []) {
            return '';
        }

        return "---\n" . Yaml::dump(
            $data,
            4,
            2,
            Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK,
        ) . "---\n";
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s') === '00:00:00' ? $value
                ->format('Y-m-d') : $value
                ->format(DateTimeInterface::ATOM);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
        }

        return $value;
    }
}
