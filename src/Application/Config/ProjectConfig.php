<?php

declare(strict_types=1);

namespace App\Application\Config;

use App\Application\Exception\ConfigurationException;
use App\Domain\Debt\AuditThresholds;
use App\Domain\Debt\TestIndex;
use App\Domain\Module\ModuleGroupingPolicy;
use App\Domain\Shared\InvalidValueException;
use App\Domain\Shared\Text;

/**
 * Configuración de un repositorio enlazado con una bóveda (contenido de .git-obsidian.json).
 */
final readonly class ProjectConfig
{
    public const FILE_NAME = '.git-obsidian.json';
    public const VERSION = 1;

    /**
     * @param list<string> $ignoredPaths
     * @param list<string> $moduleRules
     * @param list<string> $ignoredScopes
     * @param list<string> $inboxFolders
     * @param list<string> $testDirectories
     */
    public function __construct(
        public string $repositoryPath,
        public string $vaultPath,
        public string $projectName,
        public array $ignoredPaths = ModuleGroupingPolicy::DEFAULT_IGNORED_PATHS,
        public array $moduleRules = ModuleGroupingPolicy::DEFAULT_RULES,
        public array $ignoredScopes = ModuleGroupingPolicy::DEFAULT_IGNORED_SCOPES,
        public bool $inferModulesFromStructure = true,
        public string $projectsFolder = 'Proyectos',
        public string $reportsFolder = 'Bitacoras',
        public array $inboxFolders = ['Borradores', 'Inbox'],
        public string $processedFolder = 'Notas-Procesadas',
        public array $testDirectories = TestIndex::DEFAULT_DIRECTORIES,
        public int $maxMethodLines = 35,
        public int $maxComplexity = 10,
    ) {
    }

    public static function defaults(string $repositoryPath, string $vaultPath, ?string $projectName = null): self
    {
        $name = $projectName ?? self::projectNameFrom($repositoryPath);

        return new self(self::normalizePath($repositoryPath), self::normalizePath($vaultPath), $name);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, string $source = self::FILE_NAME): self
    {
        $modules = self::section($data, 'modules', $source);
        $folders = self::section($data, 'folders', $source);
        $audit = self::section($data, 'audit', $source);

        $repository = self::string($data, 'repository', $source);
        $config = new self(
            self::normalizePath($repository),
            self::normalizePath(self::string($data, 'vault', $source)),
            self::string($data, 'project', $source, self::projectNameFrom($repository)),
            self::stringList($data, 'ignored_paths', $source, ModuleGroupingPolicy::DEFAULT_IGNORED_PATHS),
            self::stringList($modules, 'rules', $source, ModuleGroupingPolicy::DEFAULT_RULES),
            self::stringList($modules, 'ignored_scopes', $source, ModuleGroupingPolicy::DEFAULT_IGNORED_SCOPES),
            self::bool($modules, 'infer_from_structure', $source, true),
            self::string($folders, 'projects', $source, 'Proyectos'),
            self::string($folders, 'reports', $source, 'Bitacoras'),
            self::stringList($folders, 'inbox', $source, ['Borradores', 'Inbox']),
            self::string($folders, 'processed', $source, 'Notas-Procesadas'),
            self::stringList($audit, 'test_directories', $source, TestIndex::DEFAULT_DIRECTORIES),
            self::int($audit, 'max_method_lines', $source, 35),
            self::int($audit, 'max_complexity', $source, 10),
        );

        try {
            $config->groupingPolicy();
            $config->auditThresholds();
        } catch (InvalidValueException $exception) {
            throw ConfigurationException::invalid($source, $exception->getMessage());
        }

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'project' => $this->projectName,
            'repository' => $this->repositoryPath,
            'vault' => $this->vaultPath,
            'ignored_paths' => $this->ignoredPaths,
            'modules' => [
                'rules' => $this->moduleRules,
                'ignored_scopes' => $this->ignoredScopes,
                'infer_from_structure' => $this->inferModulesFromStructure,
            ],
            'folders' => [
                'projects' => $this->projectsFolder,
                'reports' => $this->reportsFolder,
                'inbox' => $this->inboxFolders,
                'processed' => $this->processedFolder,
            ],
            'audit' => [
                'max_method_lines' => $this->maxMethodLines,
                'max_complexity' => $this->maxComplexity,
                'test_directories' => $this->testDirectories,
            ],
        ];
    }

    public function withVault(string $vaultPath): self
    {
        return $this->with(['vaultPath' => self::normalizePath($vaultPath)]);
    }

    public function withRepository(string $repositoryPath): self
    {
        return $this->with(['repositoryPath' => self::normalizePath($repositoryPath)]);
    }

    public function groupingPolicy(): ModuleGroupingPolicy
    {
        return ModuleGroupingPolicy::fromPatterns(
            $this->moduleRules,
            $this->ignoredPaths,
            $this->ignoredScopes,
            $this->inferModulesFromStructure,
        );
    }

    public function auditThresholds(): AuditThresholds
    {
        return new AuditThresholds($this->maxMethodLines, $this->maxComplexity);
    }

    public function projectSlug(): string
    {
        $slug = Text::slug($this->projectName);

        return $slug === '' ? 'proyecto' : $slug;
    }

    public static function normalizePath(string $path): string
    {
        $normalized = rtrim(str_replace('\\', '/', trim($path)), '/');

        return $normalized === '' && str_starts_with(trim($path), '/') ? '/' : $normalized;
    }

    private static function projectNameFrom(string $repositoryPath): string
    {
        $parts = explode('/', self::normalizePath($repositoryPath));
        $name = (string) end($parts);

        return $name === '' ? 'proyecto' : $name;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function with(array $changes): self
    {
        $values = get_object_vars($this);
        foreach ($changes as $key => $value) {
            $values[$key] = $value;
        }

        return new self(...$values);
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function section(array $data, string $key, string $source): array
    {
        $value = $data[$key] ?? [];
        if (!is_array($value)) {
            throw ConfigurationException::invalid($source, sprintf('"%s" debe ser un objeto.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $key, string $source, ?string $default = null): string
    {
        $value = $data[$key] ?? $default;
        if (!is_string($value) || trim($value) === '') {
            throw ConfigurationException::invalid($source, sprintf('"%s" debe ser un texto no vacío.', $key));
        }

        return trim($value);
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $default
     * @return list<string>
     */
    private static function stringList(array $data, string $key, string $source, array $default): array
    {
        $value = $data[$key] ?? $default;
        if (!is_array($value)) {
            throw ConfigurationException::invalid($source, sprintf('"%s" debe ser una lista de textos.', $key));
        }

        $list = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw ConfigurationException::invalid($source, sprintf('"%s" solo puede contener textos.', $key));
            }
            $list[] = $item;
        }

        return $list;
    }

    /**
     * @param array<mixed> $data
     */
    private static function int(array $data, string $key, string $source, int $default): int
    {
        $value = $data[$key] ?? $default;
        if (!is_int($value) || $value < 1) {
            throw ConfigurationException::invalid($source, sprintf('"%s" debe ser un entero positivo.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function bool(array $data, string $key, string $source, bool $default): bool
    {
        $value = $data[$key] ?? $default;
        if (!is_bool($value)) {
            throw ConfigurationException::invalid($source, sprintf('"%s" debe ser true o false.', $key));
        }

        return $value;
    }
}
