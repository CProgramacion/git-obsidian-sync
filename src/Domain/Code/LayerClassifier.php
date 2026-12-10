<?php

declare(strict_types=1);

namespace App\Domain\Code;

/**
 * Servicio de dominio que ubica archivos y tipos en una capa arquitectónica a partir de
 * convenciones de nombres, herencia y estructura de carpetas (Laravel, Symfony, Clean Architecture, React).
 */
final class LayerClassifier
{
    private const TEST_SEGMENTS = ['tests', 'test', '__tests__', 'spec', 'specs'];

    private const ELOQUENT_PARENTS = [
        'Model',
        'Illuminate\\Database\\Eloquent\\Model',
        'Authenticatable',
        'Illuminate\\Foundation\\Auth\\User',
        'Pivot',
        'Illuminate\\Database\\Eloquent\\Relations\\Pivot',
    ];

    public function classifyFile(FileAnalysis $file): Layer
    {
        $path = $this->normalize($file->path);
        $segments = $this->segments($path);

        if ($this->isTestPath($path, $segments)) {
            return Layer::Test;
        }

        if (
            $file->language === Language::Sql
            || $this->containsAny($segments, ['migrations', 'seeders', 'seeds', 'factories'])
        ) {
            return Layer::Database;
        }

        if ($file->isBlade() || $this->containsAny($segments, ['views', 'templates'])) {
            return Layer::View;
        }

        if ($file->language->isScript()) {
            return $this->classifyScript($path, $segments);
        }

        if ($file->types === [] && ($file->routes !== [] || in_array('routes', $segments, true))) {
            return Layer::Endpoint;
        }

        if ($this->containsAny($segments, ['config', 'bootstrap'])) {
            return Layer::Config;
        }

        $primary = $file->primaryType();

        return $primary === null ? Layer::Other : $this->classifyType($primary, $file->path);
    }

    public function classifyType(TypeDefinition $type, string $path): Layer
    {
        $name = $type->name;
        $segments = $this->segments($this->normalize($path));
        $parent = $type->extends ?? '';

        if ($this->isTestPath($this->normalize($path), $segments) || $this->endsWithAny($name, ['Test', 'TestCase'])) {
            return Layer::Test;
        }

        if (Language::fromPath($path)->isScript()) {
            return match (true) {
                $this->endsWithAny($name, ['Controller']) => Layer::Controller,
                $this->endsWithAny($name, ['Repository']) => Layer::Repository,
                default => $this->classifyScript($this->normalize($path), $segments),
            };
        }

        if (
            $this->endsWithAny($name, ['Migration', 'Seeder'])
            || $this->endsWithAny($parent, ['Migration', 'Seeder'], true)
            || $this->containsAny($segments, ['migrations', 'seeders', 'factories'])
        ) {
            return Layer::Database;
        }

        if ($this->endsWithAny($name, ['Repository', 'RepositoryInterface', 'Dao', 'Gateway'])) {
            return Layer::Repository;
        }

        if ($this->isHttpType($name, $parent, $segments)) {
            return Layer::Controller;
        }

        if (
            $this->endsWithAny(
                $name,
                ['ServiceProvider', 'Provider', 'Kernel', 'Bootstrap', 'Config', 'Configuration'],
            )
        ) {
            return Layer::Config;
        }

        if (
            $this->endsWithAny(
                $name,
                ['UseCase', 'Interactor', 'Handler', 'Action', 'Service', 'Workflow', 'Orchestrator'],
            )
        ) {
            return Layer::UseCase;
        }

        if ($this->isEloquentModel($type) || $this->endsWithAny($name, ['Entity', 'ValueObject', 'Aggregate'])) {
            return Layer::Domain;
        }

        if ($this->containsAny($segments, ['repositories', 'repository', 'persistence'])) {
            return Layer::Repository;
        }

        if (
            $this->containsAny(
                $segments,
                ['application', 'usecases', 'usecase', 'use-cases', 'services', 'actions', 'handlers'],
            )
        ) {
            return Layer::UseCase;
        }

        if (
            $this->containsAny(
                $segments,
                ['domain', 'entities', 'entity', 'valueobjects', 'valueobject', 'models', 'model', 'enums'],
            )
        ) {
            return Layer::Domain;
        }

        if ($this->containsAny($segments, ['providers', 'config'])) {
            return Layer::Config;
        }

        return Layer::Other;
    }

    public function isEloquentModel(TypeDefinition $type): bool
    {
        return $type->extends !== null && in_array(ltrim($type->extends, '\\'), self::ELOQUENT_PARENTS, true);
    }

    /**
     * @param list<string> $segments
     */
    private function isHttpType(string $name, string $parent, array $segments): bool
    {
        if ($this->endsWithAny($name, ['Controller', 'Middleware', 'Request', 'Resource', 'Responder'])) {
            return true;
        }

        if ($this->containsAny($segments, ['controllers', 'controller', 'middleware'])) {
            return true;
        }

        $isConsoleCommand = $this->endsWithAny($name, ['Command'])
            && ($this->containsAny($segments, ['console', 'commands', 'command', 'cli'])
                || str_ends_with($parent, 'Console\\Command\\Command')
                || str_ends_with($parent, 'Console\\Command'));

        return $isConsoleCommand || str_ends_with($parent, 'Livewire\\Component');
    }

    /**
     * @param list<string> $segments
     */
    private function classifyScript(string $path, array $segments): Layer
    {
        $file = (string) end($segments);

        if (preg_match('/\.(config|conf)\.[cm]?[jt]s$/', $file) === 1 || $this->containsAny($segments, ['config'])) {
            return Layer::Config;
        }

        if (str_contains($file, '.controller.') || $this->containsAny($segments, ['controllers'])) {
            return Layer::Controller;
        }

        if (str_contains($file, '.repository.') || $this->containsAny($segments, ['repositories'])) {
            return Layer::Repository;
        }

        if (str_contains($file, '.usecase.') || str_contains($file, '.use-case.')) {
            return Layer::UseCase;
        }

        if (str_contains($file, '.entity.') || str_contains($file, '.model.')) {
            return Layer::Domain;
        }

        if (str_contains($file, '.routes.') || str_contains($file, '.router.')) {
            return Layer::Endpoint;
        }

        if (
            preg_match('/\.(tsx|jsx)$/', $path) === 1
            || $this->containsAny($segments, [
                'components', 'pages', 'views', 'hooks', 'screens', 'layouts', 'features', 'app', 'services', 'api',
            ])
        ) {
            return Layer::View;
        }

        return Layer::Other;
    }

    /**
     * @param list<string> $segments
     */
    private function isTestPath(string $path, array $segments): bool
    {
        return $this->containsAny($segments, self::TEST_SEGMENTS)
            || preg_match('/(\.test|\.spec)\.[cm]?[jt]sx?$/', $path) === 1
            || preg_match('/Test\.php$/', $path) === 1;
    }

    private function normalize(string $path): string
    {
        return ltrim(str_replace('\\', '/', $path), '/');
    }

    /**
     * @return list<string>
     */
    private function segments(string $path): array
    {
        return array_map('mb_strtolower', explode('/', $path));
    }

    /**
     * @param list<string> $segments
     * @param list<string> $needles
     */
    private function containsAny(array $segments, array $needles): bool
    {
        array_pop($segments);

        return array_intersect($segments, $needles) !== [];
    }

    /**
     * @param list<string> $suffixes
     */
    private function endsWithAny(string $value, array $suffixes, bool $allowExact = false): bool
    {
        foreach ($suffixes as $suffix) {
            if (($allowExact || $value !== $suffix) && str_ends_with($value, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
