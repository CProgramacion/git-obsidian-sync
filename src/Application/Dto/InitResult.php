<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Application\Config\ProjectConfig;

final readonly class InitResult
{
    /**
     * @param list<string> $createdFolders
     * @param list<string> $detectedModules
     */
    public function __construct(
        public string $configPath,
        public ProjectConfig $config,
        public array $createdFolders,
        public bool $excludedLocally,
        public array $detectedModules,
        public int $commitsAnalyzed,
    ) {
    }
}
