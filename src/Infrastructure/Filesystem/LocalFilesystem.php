<?php

declare(strict_types=1);

namespace App\Infrastructure\Filesystem;

use App\Application\Exception\VaultAccessException;
use App\Domain\Note\NotePath;
use App\Domain\Shared\InvalidValueException;

/**
 * Operaciones de archivo con escritura atómica (archivo temporal + rename): si el proceso se
 * interrumpe —por ejemplo, el hook post-commit en segundo plano— nunca queda una nota a medias.
 */
final class LocalFilesystem
{
    public function resolve(string $base, string $relative): string
    {
        $base = rtrim(str_replace('\\', '/', $base), '/');
        $relative = trim(str_replace('\\', '/', $relative), '/');

        if ($relative === '') {
            return $base;
        }

        try {
            NotePath::assertSafe($relative);
        } catch (InvalidValueException) {
            throw VaultAccessException::outsideVault($relative);
        }

        return $base . '/' . $relative;
    }

    public function read(string $path): string
    {
        $contents = is_file($path) ? file_get_contents($path) : false;
        if ($contents === false) {
            throw VaultAccessException::cannotRead($path);
        }

        return $contents;
    }

    public function write(string $path, string $contents): void
    {
        $this->ensureDirectory(dirname($path));

        $temporary = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($temporary, $contents) === false) {
            throw VaultAccessException::cannotWrite($path, 'no se pudo crear el archivo temporal');
        }

        if (!rename($temporary, $path)) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            throw VaultAccessException::cannotWrite($path, 'no se pudo reemplazar el archivo');
        }
    }

    public function move(string $from, string $to): void
    {
        $this->ensureDirectory(dirname($to));

        if (rename($from, $to)) {
            return;
        }

        if (!copy($from, $to) || !unlink($from)) {
            throw VaultAccessException::cannotWrite($to, 'no se pudo mover el archivo');
        }
    }

    /**
     * @return bool true si el directorio se ha creado ahora
     */
    public function ensureDirectory(string $directory): bool
    {
        if (is_dir($directory)) {
            return false;
        }

        if (!mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw VaultAccessException::cannotWrite($directory, 'no se pudo crear la carpeta');
        }

        return true;
    }

    /**
     * Ruta libre: "Nota.md", "Nota (2).md", "Nota (3).md"...
     */
    public function uniquePath(string $path): string
    {
        if (!file_exists($path)) {
            return $path;
        }

        $directory = dirname($path);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $stem = pathinfo($path, PATHINFO_FILENAME);
        $suffix = $extension === '' ? '' : '.' . $extension;

        for ($i = 2;; $i++) {
            $candidate = sprintf('%s/%s (%d)%s', $directory, $stem, $i, $suffix);
            if (!file_exists($candidate)) {
                return $candidate;
            }
        }
    }

    public function relative(string $base, string $path): string
    {
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
