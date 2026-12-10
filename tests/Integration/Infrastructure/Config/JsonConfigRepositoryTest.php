<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Exception\ConfigurationException;
use App\Infrastructure\Config\JsonConfigRepository;
use Tests\Support\TemporaryDirectory;

describe('JsonConfigRepository', function (): void {
    it('guarda JSON legible y lo vuelve a cargar', function (): void {
        $repo = TemporaryDirectory::create();
        try {
            $repository = new JsonConfigRepository();
            $config = ProjectConfig::defaults($repo, '/home/ana/Obsidian/Bóveda', 'Plataforma Ambiental');

            $path = $repository->save($repo, $config);
            $json = (string) file_get_contents($path);

            expect($path)->toBe($repo . '/.git-obsidian.json')
                ->and($repository->exists($repo))->toBeTrue()
                ->and($json)->toContain('"vault": "/home/ana/Obsidian/Bóveda"')
                ->and($json)->toContain("    \"ignored_paths\": [\n        \"vendor\"")
                ->and($repository->load($repo)->toArray())->toBe($config->toArray());
        } finally {
            TemporaryDirectory::remove($repo);
        }
    });

    it('explica los errores de archivos ausentes o mal formados', function (): void {
        $repo = TemporaryDirectory::create();
        try {
            $repository = new JsonConfigRepository();

            expect(fn () => $repository->load($repo))->toThrow(ConfigurationException::class, 'git-obsidian init');

            file_put_contents($repo . '/.git-obsidian.json', '{"vault": ');
            expect(fn () => $repository->load($repo))->toThrow(ConfigurationException::class, 'JSON mal formado');

            file_put_contents($repo . '/.git-obsidian.json', '"texto"');
            expect(fn () => $repository->load($repo))->toThrow(ConfigurationException::class, 'objeto JSON');
        } finally {
            TemporaryDirectory::remove($repo);
        }
    });
});
