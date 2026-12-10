<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Llamada HTTP realizada desde el frontend (fetch, axios...).
 */
final readonly class ApiCall
{
    public string $method;

    public function __construct(string $method, public string $url, public int $line = 1)
    {
        $this->method = strtoupper(trim($method)) === '' ? 'GET' : strtoupper(trim($method));
    }

    public function normalizedPath(): string
    {
        return EndpointPath::normalize($this->url);
    }

    public function label(): string
    {
        return sprintf('%s %s', $this->method, $this->normalizedPath());
    }
}
