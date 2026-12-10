<?php

declare(strict_types=1);

namespace App\Infrastructure\Config;

use App\Application\Config\ProjectConfig;
use App\Application\Exception\ConfigurationException;
use App\Application\Exception\VaultAccessException;
use App\Application\Port\ConfigRepositoryInterface;
use App\Infrastructure\Filesystem\LocalFilesystem;
use JsonException;

/**
 * Lee y escribe .git-obsidian.json en la raíz del repositorio.
 */
final readonly class JsonConfigRepository implements ConfigRepositoryInterface
{
    public function __construct(private LocalFilesystem $filesystem = new LocalFilesystem())
    {
    }

    public function pathFor(string $repository): string
    {
        return rtrim(str_replace('\\', '/', $repository), '/') . '/' . ProjectConfig::FILE_NAME;
    }

    public function exists(string $repository): bool
    {
        return is_file($this->pathFor($repository));
    }

    public function load(string $repository): ProjectConfig
    {
        $path = $this->pathFor($repository);
        if (!is_file($path)) {
            throw ConfigurationException::notFound($path);
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw ConfigurationException::notFound($path);
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw ConfigurationException::invalid($path, 'JSON mal formado (' . $exception->getMessage() . ').');
        }

        if (!is_array($data)) {
            throw ConfigurationException::invalid($path, 'se esperaba un objeto JSON.');
        }

        return ProjectConfig::fromArray($data, $path);
    }

    public function save(string $repository, ProjectConfig $config): string
    {
        $path = $this->pathFor($repository);

        try {
            $json = json_encode(
                $config->toArray(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            );
            $this->filesystem->write($path, $json . "\n");
        } catch (JsonException | VaultAccessException $exception) {
            throw ConfigurationException::unwritable($path, $exception->getMessage());
        }

        return $path;
    }
}
