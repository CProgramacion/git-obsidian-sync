<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Exception\RepositoryNotFoundException;
use App\Application\Exception\VaultNotConfiguredException;
use App\Application\Service\ProjectContextResolver;
use Tests\Support\InMemoryConfigRepository;
use Tests\Support\InMemoryGitRepository;

describe('ProjectContextResolver', function (): void {
    it('combina la configuración guardada con las opciones (las opciones mandan)', function (): void {
        $configs = new InMemoryConfigRepository();
        $configs->save('/repos/demo', ProjectConfig::defaults('/repos/demo', '/boveda/guardada', 'Demo'));
        $resolver = new ProjectContextResolver(new InMemoryGitRepository(), $configs);

        $fromConfig = $resolver->forRepository('/repos/demo/src', null);
        $overridden = $resolver->forRepository('/repos/demo', '/boveda/otra');

        expect($fromConfig->vaultPath)->toBe('/boveda/guardada')
            ->and($fromConfig->configLoaded)->toBeTrue()
            ->and($fromConfig->config->projectName)->toBe('Demo')
            ->and($overridden->vaultPath)->toBe('/boveda/otra');
    });

    it('funciona sin configuración si se indica la bóveda', function (): void {
        $context = (new ProjectContextResolver(new InMemoryGitRepository(), new InMemoryConfigRepository()))
            ->forRepository('/repos/demo', '/boveda');

        expect($context->configLoaded)->toBeFalse()
            ->and($context->config->projectName)->toBe('demo')
            ->and($context->repositoryPath)->toBe('/repos/demo');
    });

    it('explica qué falta cuando no hay repositorio o bóveda', function (): void {
        $resolver = new ProjectContextResolver(new InMemoryGitRepository(), new InMemoryConfigRepository());

        expect(fn () => $resolver->forRepository('/otro/lugar', '/v'))->toThrow(RepositoryNotFoundException::class)
            ->and(fn () => $resolver->forRepository('/repos/demo', null))
            ->toThrow(VaultNotConfiguredException::class, 'git-obsidian init')
            ->and(fn () => $resolver->forVault(null, '/otro/lugar'))->toThrow(VaultNotConfiguredException::class);
    });

    it('resuelve solo la bóveda para el comando inbox', function (): void {
        $configs = new InMemoryConfigRepository();
        $configs->save('/repos/demo', ProjectConfig::defaults('/repos/demo', '/boveda/guardada'));
        $resolver = new ProjectContextResolver(new InMemoryGitRepository(), $configs);

        expect($resolver->forVault(null, '/repos/demo')->vaultPath)->toBe('/boveda/guardada')
            ->and($resolver->forVault('/manual', null)->vaultPath)->toBe('/manual')
            ->and($resolver->forVault('/manual', null)->configLoaded)->toBeFalse();
    });
});
