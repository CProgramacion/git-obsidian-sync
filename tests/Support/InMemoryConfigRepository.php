<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Config\ProjectConfig;
use App\Application\Exception\ConfigurationException;
use App\Application\Port\ConfigRepositoryInterface;

final class InMemoryConfigRepository implements ConfigRepositoryInterface
{
    /** @var array<string, ProjectConfig> */
    public array $configs = [];

    public function pathFor(string $repository): string
    {
        return $repository . '/' . ProjectConfig::FILE_NAME;
    }

    public function exists(string $repository): bool
    {
        return isset($this->configs[$repository]);
    }

    public function load(string $repository): ProjectConfig
    {
        return $this->configs[$repository] ?? throw ConfigurationException::notFound($this->pathFor($repository));
    }

    public function save(string $repository, ProjectConfig $config): string
    {
        $this->configs[$repository] = $config;

        return $this->pathFor($repository);
    }
}
