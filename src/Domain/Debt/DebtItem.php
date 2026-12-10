<?php

declare(strict_types=1);

namespace App\Domain\Debt;

use App\Domain\Shared\Text;

/**
 * Hallazgo de deuda técnica. Su identidad (id) es estable aunque cambien las líneas del archivo,
 * para que el estado del checklist en Obsidian sobreviva a nuevas auditorías.
 */
final readonly class DebtItem
{
    public function __construct(
        public DebtCategory $category,
        public DebtSeverity $severity,
        public string $path,
        public ?int $line,
        public string $message,
        public string $suggestion,
        public ?string $symbol = null,
        public string $fingerprint = '',
    ) {
    }

    public function id(): string
    {
        return Text::shortHash(implode('|', [
            $this->category->value,
            $this->path,
            $this->symbol ?? '',
            $this->fingerprint !== '' ? $this->fingerprint : $this->message,
        ]), 8);
    }

    /**
     * ID de bloque de Obsidian (^debt-xxxxxxxx) que permite enlazar y recordar el ítem.
     */
    public function blockId(): string
    {
        return 'debt-' . $this->id();
    }

    public function location(): string
    {
        return $this->line === null ? $this->path : $this->path . ':' . $this->line;
    }
}
