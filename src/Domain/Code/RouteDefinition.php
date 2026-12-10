<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Ruta HTTP declarada (Route::get de Laravel, #[Route] de Symfony...).
 */
final readonly class RouteDefinition
{
    public string $method;

    public function __construct(
        string $method,
        public string $path,
        public ?string $controller = null,
        public ?string $action = null,
        public int $line = 1,
    ) {
        $this->method = strtoupper(trim($method)) === '' ? 'ANY' : strtoupper(trim($method));
    }

    public function normalizedPath(): string
    {
        return EndpointPath::normalize($this->path);
    }

    public function label(): string
    {
        return sprintf('%s %s', $this->method, '/' . ltrim($this->path, '/'));
    }

    public function controllerShortName(): ?string
    {
        if ($this->controller === null) {
            return null;
        }

        $parts = explode('\\', $this->controller);

        return end($parts) ?: null;
    }
}
