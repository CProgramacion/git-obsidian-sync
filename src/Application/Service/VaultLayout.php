<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Application\Config\ProjectConfig;
use App\Domain\Module\ModuleName;
use App\Domain\Note\NotePath;
use App\Domain\Time\DateRange;
use DateTimeImmutable;

/**
 * Dónde vive cada nota dentro de la bóveda.
 */
final readonly class VaultLayout
{
    public const INDEX_NOTE = '_Indice.md';
    public const ARCHIVE_FOLDER = '.git-obsidian/borradores-originales';

    public function __construct(private ProjectConfig $config)
    {
    }

    public function projectFolder(): string
    {
        return NotePath::join($this->config->projectsFolder, NotePath::sanitizeSegment($this->config->projectName));
    }

    public function moduleNote(ModuleName $module): string
    {
        return NotePath::join($this->projectFolder(), NotePath::sanitizeSegment($module->value()) . '.md');
    }

    public function indexNote(): string
    {
        return NotePath::join($this->projectFolder(), self::INDEX_NOTE);
    }

    public function reportNote(DateRange $range): string
    {
        return NotePath::join($this->config->reportsFolder, 'Reporte-' . $range->start()->format('Y-m-d') . '.md');
    }

    public function processedFolder(): string
    {
        return NotePath::join($this->config->processedFolder);
    }

    /**
     * @return list<string>
     */
    public function inboxFolders(): array
    {
        return array_map(static fn (string $folder): string => NotePath::join($folder), $this->config->inboxFolders);
    }

    public function archiveFolder(DateTimeImmutable $now): string
    {
        return NotePath::join(self::ARCHIVE_FOLDER, $now->format('Y-m-d'));
    }

    /**
     * @return list<string> carpetas base que init crea en la bóveda
     */
    public function baseFolders(): array
    {
        return array_values(array_unique([
            NotePath::join($this->config->projectsFolder),
            $this->projectFolder(),
            NotePath::join($this->config->reportsFolder),
            ...$this->inboxFolders(),
            $this->processedFolder(),
        ]));
    }

    /**
     * Destino de un [[WikiLink]] a una nota (ruta sin la extensión .md).
     */
    public static function linkTarget(string $notePath): string
    {
        return preg_replace('/\.md$/i', '', $notePath) ?? $notePath;
    }
}
