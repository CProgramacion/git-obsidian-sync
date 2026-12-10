<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Normalización de rutas HTTP para poder enlazar llamadas del frontend con rutas del backend:
 * "/api/respel/{id}", "/api/respel/:id" y "`/api/respel/${id}`" se normalizan a "/api/respel/{}".
 */
final class EndpointPath
{
    private function __construct()
    {
    }

    public static function normalize(string $path): string
    {
        $path = trim($path);
        $path = preg_replace('#^[a-z][a-z0-9+.-]*://[^/]+#i', '', $path) ?? $path;
        $path = explode('?', $path, 2)[0];
        $path = explode('#', $path, 2)[0];
        $path = preg_replace('/\$\{[^}]*\}|\{[^}]*\}|(?<=\/):[A-Za-z_]\w*/', '{}', $path) ?? $path;
        $path = '/' . trim($path, '/');

        return preg_replace('#/{2,}#', '/', $path) ?? $path;
    }
}
