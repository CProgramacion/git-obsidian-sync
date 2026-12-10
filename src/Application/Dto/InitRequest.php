<?php

declare(strict_types=1);

namespace App\Application\Dto;

final readonly class InitRequest
{
    public function __construct(
        public string $repositoryPath,
        public string $vaultPath,
        public ?string $projectName = null,
        public bool $force = false,
    ) {
    }
}
