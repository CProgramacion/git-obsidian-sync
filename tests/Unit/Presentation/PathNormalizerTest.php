<?php

declare(strict_types=1);

use App\Presentation\Cli\PathNormalizer;
use App\Presentation\Cli\TimezoneDetector;

describe('PathNormalizer', function (): void {
    it('resuelve rutas relativas, ~ y segmentos . y ..', function (string $input, string $expected): void {
        expect((new PathNormalizer('/home/ana/proyectos/app', '/home/ana'))->absolute($input))->toBe($expected);
    })->with([
        ['', '/home/ana/proyectos/app'],
        ['.', '/home/ana/proyectos/app'],
        ['../boveda', '/home/ana/proyectos/boveda'],
        ['~/Obsidian/Bóveda', '/home/ana/Obsidian/Bóveda'],
        ['/abs//ruta/./x/../y/', '/abs/ruta/y'],
        ['C:\\Users\\Ana\\Obsidian', 'C:/Users/Ana/Obsidian'],
    ]);

    it('normaliza el directorio de trabajo', function (): void {
        expect((new PathNormalizer('/a/b/../c/'))->workingDirectory())->toBe('/a/c')
            ->and(PathNormalizer::fromEnvironment()->workingDirectory())->toStartWith('/');
    });
});

describe('TimezoneDetector', function (): void {
    it('prioriza GIT_OBSIDIAN_TZ si es válida', function (): void {
        $previous = getenv('GIT_OBSIDIAN_TZ');
        putenv('GIT_OBSIDIAN_TZ=America/Bogota');
        try {
            expect((new TimezoneDetector())->detect())->toBe('America/Bogota');
            putenv('GIT_OBSIDIAN_TZ=Zona/Inventada');
            expect((new TimezoneDetector())->detect())->not->toBe('Zona/Inventada');
        } finally {
            putenv($previous === false ? 'GIT_OBSIDIAN_TZ' : 'GIT_OBSIDIAN_TZ=' . $previous);
        }
    });
});
