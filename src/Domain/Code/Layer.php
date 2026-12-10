<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Capas de la arquitectura, en el orden en que fluye una petición.
 */
enum Layer: string
{
    case View = 'vista';
    case Endpoint = 'endpoint';
    case Controller = 'controlador';
    case UseCase = 'caso-de-uso';
    case Domain = 'dominio';
    case Repository = 'repositorio';
    case Database = 'base-de-datos';
    case Config = 'configuracion';
    case Test = 'test';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::View => 'Vista',
            self::Endpoint => 'Endpoint',
            self::Controller => 'Controlador',
            self::UseCase => 'Caso de uso',
            self::Domain => 'Dominio',
            self::Repository => 'Repositorio',
            self::Database => 'Base de datos',
            self::Config => 'Configuración',
            self::Test => 'Test',
            self::Other => 'Otro',
        };
    }

    public function order(): int
    {
        return match ($this) {
            self::View => 1,
            self::Endpoint => 2,
            self::Controller => 3,
            self::UseCase => 4,
            self::Domain => 5,
            self::Repository => 6,
            self::Database => 7,
            self::Config => 8,
            self::Test => 9,
            self::Other => 10,
        };
    }

    /**
     * Capas que se dibujan en el mapa de arquitectura.
     */
    public function isArchitectural(): bool
    {
        return $this->order() <= 7;
    }
}
