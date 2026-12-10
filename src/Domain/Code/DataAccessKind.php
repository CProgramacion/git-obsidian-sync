<?php

declare(strict_types=1);

namespace App\Domain\Code;

enum DataAccessKind: string
{
    case DbFacade = 'db-facade';
    case RawSql = 'sql-directo';
    case Pdo = 'pdo';
    case Schema = 'schema';

    public function label(): string
    {
        return match ($this) {
            self::DbFacade => 'fachada DB::',
            self::RawSql => 'consulta SQL directa',
            self::Pdo => 'conexión PDO',
            self::Schema => 'definición de esquema',
        };
    }

    /**
     * Accesos que constituyen una consulta directa a la base de datos.
     */
    public function isQuery(): bool
    {
        return $this !== self::Schema;
    }
}
