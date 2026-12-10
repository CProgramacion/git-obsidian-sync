<?php

declare(strict_types=1);

namespace Tests\Support;

final class TemporaryDirectory
{
    public static function create(string $prefix = 'git-obsidian-test-'): string
    {
        $path = str_replace('\\', '/', sys_get_temp_dir()) . '/' . $prefix . bin2hex(random_bytes(6));
        mkdir($path, 0775, true);

        return $path;
    }

    public static function remove(string $path): void
    {
        GitFixtureBuilder::removeDirectory($path);
    }
}
