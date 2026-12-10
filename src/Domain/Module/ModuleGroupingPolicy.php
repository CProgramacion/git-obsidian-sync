<?php

declare(strict_types=1);

namespace App\Domain\Module;

/**
 * Política configurable que gobierna cómo se agrupan commits y archivos en módulos.
 */
final readonly class ModuleGroupingPolicy
{
    public const DEFAULT_RULES = [
        'app/Modules/{module}/**',
        'src/Modules/{module}/**',
        'modules/{module}/**',
        'Modules/{module}/**',
        'src/modules/{module}/**',
        'src/features/{module}/**',
        'resources/js/features/{module}/**',
        'resources/js/Pages/{module}/**',
        'packages/{module}/**',
    ];

    public const DEFAULT_IGNORED_PATHS = [
        'vendor',
        'node_modules',
        '.git',
        'storage',
        'bootstrap/cache',
        'public/build',
        'dist',
        'coverage',
    ];

    public const DEFAULT_IGNORED_SCOPES = [
        'deps', 'deps-dev', 'dependencies', 'ci', 'cd', 'build', 'release', 'config', 'docs', 'readme',
        'changelog', 'test', 'tests', 'lint', 'format', 'style', 'wip', 'git', 'gitignore', 'composer',
        'npm', 'yarn', 'docker', 'main', 'master', 'all', 'general', 'misc', 'varios', 'repo', 'init',
    ];

    /**
     * Carpetas técnicas que no identifican un módulo de negocio al inferir por estructura.
     */
    public const LAYER_FOLDERS = [
        'app', 'src', 'lib', 'libs', 'source', 'http', 'controllers', 'controller', 'models', 'model',
        'services', 'service', 'repositories', 'repository', 'providers', 'console', 'commands', 'command',
        'exceptions', 'events', 'listeners', 'jobs', 'mail', 'notifications', 'policies', 'rules',
        'middleware', 'requests', 'resources', 'domain', 'application', 'infrastructure', 'presentation',
        'core', 'shared', 'common', 'utils', 'util', 'helpers', 'support', 'config', 'components',
        'component', 'hooks', 'pages', 'views', 'view', 'layouts', 'styles', 'assets', 'types', 'interfaces',
        'contracts', 'enums', 'dto', 'dtos', 'entities', 'entity', 'valueobjects', 'valueobject',
        'value-objects', 'usecases', 'usecase', 'use-cases', 'actions', 'handlers', 'queries',
        'persistence', 'database', 'migrations', 'seeders', 'factories', 'sql', 'db', 'schema', 'schemas', 'routes',
        'public', 'api', 'web',
        'cli', 'bin', 'scripts', 'docs', 'js', 'ts', 'css', 'scss', 'images', 'img', 'fonts', 'i18n',
        'locales', 'lang', 'store', 'stores', 'state', 'context', 'contexts', 'router', 'routing',
        'features', 'modules', 'packages', 'frontend', 'backend', 'client', 'server', 'mobile', 'main',
        'java', 'kotlin', 'php', 'python', 'go', 'adapters', 'adapter', 'ports', 'port', 'gateways',
        'mappers', 'serializers', 'validators', 'traits', 'concerns', 'casts', 'observers', 'broadcasting',
        'livewire', 'filament', 'nova', 'templates', 'partials', 'widgets', 'screens', 'containers',
    ];

    /**
     * @param list<ModulePathRule> $rules
     * @param list<string> $ignoredScopes
     */
    public function __construct(
        public array $rules,
        public PathFilter $ignored,
        public array $ignoredScopes = self::DEFAULT_IGNORED_SCOPES,
        public bool $inferFromStructure = true,
        public ?ModuleName $fallbackModule = null,
    ) {
    }

    public static function defaults(): self
    {
        return self::fromPatterns(self::DEFAULT_RULES, self::DEFAULT_IGNORED_PATHS);
    }

    /**
     * @param list<string> $rulePatterns
     * @param list<string> $ignoredPaths
     * @param list<string> $ignoredScopes
     */
    public static function fromPatterns(
        array $rulePatterns,
        array $ignoredPaths,
        array $ignoredScopes = self::DEFAULT_IGNORED_SCOPES,
        bool $inferFromStructure = true,
        ?ModuleName $fallbackModule = null,
    ): self {
        return new self(
            array_map(
                static fn (string $pattern): ModulePathRule => ModulePathRule::fromPattern($pattern),
                $rulePatterns,
            ),
            PathFilter::fromPatterns($ignoredPaths),
            array_values(array_map(static fn (string $scope): string => mb_strtolower(trim($scope)), $ignoredScopes)),
            $inferFromStructure,
            $fallbackModule,
        );
    }

    public function isIgnoredScope(string $scope): bool
    {
        return in_array(mb_strtolower(trim($scope)), $this->ignoredScopes, true);
    }

    public function isLayerFolder(string $segment): bool
    {
        return in_array(mb_strtolower($segment), self::LAYER_FOLDERS, true);
    }
}
