<?php

declare(strict_types=1);

namespace App\Infrastructure\Git;

use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use App\Domain\Shared\InvalidValueException;
use DateTimeImmutable;
use Exception;

/**
 * Interpreta la salida de `git log -z --raw --numstat` con el formato de {@see self::FORMAT}.
 *
 * Cada commit empieza con el separador de registro \x1e; los campos van separados por \x1f y,
 * tras el último, llegan las entradas raw (":100644 100644 a b M\0ruta\0") y numstat
 * ("12\t3\truta\0"), todas terminadas en NUL, por lo que cualquier nombre de archivo es seguro.
 */
final class GitLogParser
{
    public const FORMAT = '%x1e%H%x1f%an%x1f%ae%x1f%aI%x1f%s%x1f%b%x1f';

    private const RECORD_SEPARATOR = "\x1e";
    private const FIELD_SEPARATOR = "\x1f";

    /**
     * @return list<Commit>
     */
    public function parse(string $output): array
    {
        $commits = [];

        foreach (explode(self::RECORD_SEPARATOR, $output) as $record) {
            if (trim($record, "\0\n\r ") === '') {
                continue;
            }

            $fields = explode(self::FIELD_SEPARATOR, $record, 7);
            if (count($fields) < 7) {
                continue;
            }

            [$hash, $name, $email, $date, $subject, $body, $rest] = $fields;

            try {
                $commits[] = new Commit(
                    CommitHash::fromString($hash),
                    $name,
                    $email,
                    new DateTimeImmutable($date),
                    $subject,
                    trim($body),
                    $this->parseChanges($rest),
                );
            } catch (InvalidValueException | Exception) {
                continue;
            }
        }

        return $commits;
    }

    /**
     * @return list<FileChange>
     */
    private function parseChanges(string $rest): array
    {
        $tokens = explode("\0", $rest);
        $count = count($tokens);
        $types = [];
        $stats = [];

        for ($i = 0; $i < $count; $i++) {
            $token = ltrim($tokens[$i], "\n");
            if ($token === '') {
                continue;
            }

            if ($token[0] === ':') {
                $parts = preg_split('/\s+/', trim($token)) ?: [];
                $status = (string) end($parts);
                $path = $tokens[++$i] ?? '';
                if (
                    ChangeType::fromStatus($status) === ChangeType::Renamed
                    || ChangeType::fromStatus($status) === ChangeType::Copied
                ) {
                    $path = $tokens[++$i] ?? $path;
                }

                if ($path !== '') {
                    $types[$path] = ChangeType::fromStatus($status);
                }
                continue;
            }

            if (preg_match('/^(\d+|-)\t(\d+|-)\t(.*)$/s', $token, $match) === 1) {
                $path = $match[3];
                if ($path === '') {
                    $i++;
                    $path = $tokens[++$i] ?? '';
                }

                $stats[$path] = [
                    $match[1] === '-' ? null : (int) $match[1],
                    $match[2] === '-' ? null : (int) $match[2],
                ];
            }
        }

        $changes = [];
        foreach ($types as $path => $type) {
            [$additions, $deletions] = $stats[$path] ?? [null, null];
            $changes[] = new FileChange((string) $path, $type, $additions, $deletions);
        }

        return $changes;
    }
}
