<?php

declare(strict_types=1);

namespace App\Application\Port;

/**
 * Puerto para informar del progreso de tareas largas sin acoplar los casos de uso a la consola.
 */
interface ProgressReporterInterface
{
    public function start(int $total, string $message): void;

    public function advance(string $detail = ''): void;

    public function finish(): void;
}
