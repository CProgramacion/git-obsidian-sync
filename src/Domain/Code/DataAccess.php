<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Acceso a base de datos detectado en el código (DB::, SQL literal, PDO o Schema).
 */
final readonly class DataAccess
{
    /**
     * @param list<string> $tables
     */
    public function __construct(
        public DataAccessKind $kind,
        public int $line,
        public string $snippet,
        public array $tables = [],
    ) {
    }
}
