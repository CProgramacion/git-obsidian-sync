<?php

declare(strict_types=1);

namespace App\Domain\Module;

use App\Domain\Git\Commit;
use App\Domain\Shared\InvalidValueException;
use App\Domain\Shared\Text;

/**
 * Servicio de dominio que agrupa commits dispersos en módulos combinando cinco señales en cascada:
 *
 * 1. Reglas de ruta explícitas ("app/Modules/{module}/**") y, opcionalmente, estructura de carpetas.
 * 2. Pistas del autor: scope de Conventional Commits ("feat(respel): ...") o prefijo ("Respel: ...").
 * 3. Co-cambio: archivos que se modifican junto a archivos ya asignados heredan su módulo.
 * 4. Afinidad de nombres: "RespelController.php" o "corrige respel" apuntan al módulo Respel.
 * 5. Módulo de respaldo opcional para lo que quede sin asignar.
 */
final readonly class ModuleResolver
{
    private const MIN_AFFINITY_LENGTH = 3;

    private const NON_MODULE_SEGMENTS = ['tests', 'test', 'spec', '__tests__', '__mocks__', 'fixtures', 'stubs'];

    public function __construct(private ModuleGroupingPolicy $policy)
    {
    }

    public function policy(): ModuleGroupingPolicy
    {
        return $this->policy;
    }

    /**
     * @param list<Commit> $commits
     */
    public function group(array $commits): ModuleGrouping
    {
        usort(
            $commits,
            static fn (Commit $a, Commit $b): int => [$a->authoredAt(), $a->hash()->value()]
                <=> [$b->authoredAt(), $b->hash()->value()],
        );

        /** @var array<string, Module> $modules */
        $modules = [];
        /** @var array<string, array<string, int>> $votes ruta => clave de módulo => votos */
        $votes = [];
        $pending = [];

        foreach ($commits as $commit) {
            $paths = $this->relevantPaths($commit);
            $keys = [];

            foreach ($paths as $path) {
                $ownership = $this->ownershipOf($path);
                if ($ownership === null) {
                    continue;
                }

                $module = $this->moduleFor($modules, $ownership->name);
                $module->attachPath($path);
                $module->attachRoot($ownership->root);
                $keys[$module->name()->key()] = true;
            }

            foreach ($this->hintedModules($commit) as $name) {
                $keys[$this->moduleFor($modules, $name)->name()->key()] = true;
            }

            if ($keys === []) {
                $pending[] = $commit;
                continue;
            }

            $this->assign($commit, array_map('strval', array_keys($keys)), $modules, $votes);
        }

        $pending = $this->assignByCoChange($pending, $modules, $votes);
        $pending = $this->assignByAffinity($pending, $modules, $votes);
        $pending = $this->assignToFallback($pending, $modules, $votes);
        $shared = $this->attributeVotedPaths($modules, $votes);

        return new ModuleGrouping($modules, $pending, $shared);
    }

    /**
     * Pertenencia estructural de una ruta: reglas explícitas primero y, si está activa, estructura.
     */
    public function ownershipOf(string $path): ?ModuleOwnership
    {
        if ($this->policy->ignored->isIgnored($path)) {
            return null;
        }

        foreach ($this->policy->rules as $rule) {
            $segment = $rule->match($path);
            $root = $rule->rootFor($path);
            $name = $segment === null ? null : $this->tryName($segment);

            if ($name !== null && $root !== null) {
                return new ModuleOwnership($name, $root, true);
            }
        }

        return $this->policy->inferFromStructure ? $this->structuralOwnership($path) : null;
    }

    /**
     * Módulo al que pertenece una ruta según la agrupación existente, su estructura o su nombre.
     */
    public function resolveName(string $path, ModuleGrouping $grouping): ?ModuleName
    {
        $module = $grouping->moduleOfPath($path);
        if ($module !== null) {
            return $module->name();
        }

        $ownership = $this->ownershipOf($path);
        if ($ownership !== null) {
            return $grouping->find($ownership->name->value())?->name() ?? $ownership->name;
        }

        $keys = array_map(static fn (Module $m): string => $m->name()->key(), $grouping->modules());
        $key = $this->bestAffinity($this->pathCandidates($path), $keys);

        return $key === null ? null : $grouping->find($key)?->name();
    }

    /**
     * @param list<Commit> $pending
     * @param array<string, Module> $modules
     * @param array<string, array<string, int>> $votes
     * @return list<Commit>
     */
    private function assignByCoChange(array $pending, array $modules, array &$votes): array
    {
        do {
            $changed = false;
            $remaining = [];

            foreach ($pending as $commit) {
                $scores = [];
                foreach ($this->relevantPaths($commit) as $path) {
                    foreach ($votes[$path] ?? [] as $key => $count) {
                        $scores[$key] = ($scores[$key] ?? 0) + $count;
                    }
                }

                $best = $this->bestKey($scores);
                if ($best === null) {
                    $remaining[] = $commit;
                    continue;
                }

                $this->assign($commit, [$best], $modules, $votes);
                $changed = true;
            }

            $pending = $remaining;
        } while ($changed && $pending !== []);

        return $pending;
    }

    /**
     * @param list<Commit> $pending
     * @param array<string, Module> $modules
     * @param array<string, array<string, int>> $votes
     * @return list<Commit>
     */
    private function assignByAffinity(array $pending, array $modules, array &$votes): array
    {
        $keys = array_map('strval', array_keys($modules));
        if ($keys === []) {
            return $pending;
        }

        $remaining = [];
        foreach ($pending as $commit) {
            $scores = [];

            foreach ($this->relevantPaths($commit) as $path) {
                $key = $this->bestAffinity($this->pathCandidates($path), $keys);
                if ($key !== null) {
                    $scores[$key] = ($scores[$key] ?? 0) + 1;
                }
            }

            $subjectKey = $this->bestAffinity($this->textCandidates($commit->subject()), $keys);
            if ($subjectKey !== null) {
                $scores[$subjectKey] = ($scores[$subjectKey] ?? 0) + 2;
            }

            $best = $this->bestKey($scores);
            if ($best === null) {
                $remaining[] = $commit;
                continue;
            }

            $this->assign($commit, [$best], $modules, $votes);
        }

        return $remaining;
    }

    /**
     * @param list<Commit> $pending
     * @param array<string, Module> $modules
     * @param array<string, array<string, int>> $votes
     * @return list<Commit>
     */
    private function assignToFallback(array $pending, array &$modules, array &$votes): array
    {
        $fallback = $this->policy->fallbackModule;
        if ($fallback === null || $pending === []) {
            return $pending;
        }

        $module = $this->moduleFor($modules, $fallback);
        foreach ($pending as $commit) {
            $this->assign($commit, [$module->name()->key()], $modules, $votes);
        }

        return [];
    }

    /**
     * Atribuye los archivos sin dueño estructural al módulo con más commits que los tocan.
     * Los archivos transversales (3+ módulos sin mayoría) se marcan como compartidos.
     *
     * @param array<string, Module> $modules
     * @param array<string, array<string, int>> $votes
     * @return list<string>
     */
    private function attributeVotedPaths(array $modules, array $votes): array
    {
        $shared = [];

        foreach ($votes as $path => $counts) {
            $path = (string) $path;
            $best = $this->bestKey($counts);
            if ($best === null || !isset($modules[$best])) {
                continue;
            }

            $total = array_sum($counts);
            if (count($counts) >= 3 && $counts[$best] * 2 < $total) {
                $shared[] = $path;
                continue;
            }

            $modules[$best]->attachPath($path);
        }

        sort($shared);

        return $shared;
    }

    /**
     * @param list<string> $keys
     * @param array<string, Module> $modules
     * @param array<string, array<string, int>> $votes
     */
    private function assign(Commit $commit, array $keys, array $modules, array &$votes): void
    {
        foreach ($keys as $key) {
            $modules[$key]->recordCommit($commit);
        }

        foreach ($this->relevantPaths($commit) as $path) {
            if ($this->ownershipOf($path) !== null) {
                continue;
            }

            foreach ($keys as $key) {
                $votes[$path][$key] = ($votes[$path][$key] ?? 0) + 1;
            }
        }
    }

    /**
     * @param array<string, Module> $modules
     */
    private function moduleFor(array &$modules, ModuleName $name): Module
    {
        return $modules[$name->key()] ??= new Module($name);
    }

    /**
     * @return list<ModuleName>
     */
    private function hintedModules(Commit $commit): array
    {
        $names = [];

        foreach ($commit->conventional()->moduleHints() as $hint) {
            $parts = explode('/', $hint);
            $hint = trim((string) end($parts));

            if ($hint === '' || $this->policy->isIgnoredScope($hint)) {
                continue;
            }

            $name = $this->tryName($hint);
            if ($name !== null) {
                $names[] = $name;
            }
        }

        return $names;
    }

    private function structuralOwnership(string $path): ?ModuleOwnership
    {
        $segments = explode('/', trim($path, '/'));
        array_pop($segments);
        $root = [];

        foreach ($segments as $segment) {
            $root[] = $segment;
            $lower = mb_strtolower($segment);

            if (
                $segment === ''
                || str_starts_with($segment, '.')
                || in_array($lower, self::NON_MODULE_SEGMENTS, true)
            ) {
                return null;
            }

            if (
                $this->policy->isLayerFolder($segment)
                || mb_strlen($segment) <= 2
                || preg_match('/^v?\d+$/i', $segment) === 1
            ) {
                continue;
            }

            $name = $this->tryName($segment);

            return $name === null ? null : new ModuleOwnership($name, implode('/', $root), false);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function relevantPaths(Commit $commit): array
    {
        return array_values(array_filter(
            $commit->paths(),
            fn (string $path): bool => !$this->policy->ignored->isIgnored($path),
        ));
    }

    /**
     * Claves candidatas (uniones de 1 a 4 palabras contiguas) de los directorios y el nombre del archivo.
     *
     * @return array<string, true>
     */
    private function pathCandidates(string $path): array
    {
        $segments = explode('/', trim($path, '/'));
        $file = (string) array_pop($segments);
        $stem = explode('.', $file)[0];
        $segments[] = $stem;

        $candidates = [];
        foreach ($segments as $segment) {
            $candidates += $this->wordJoins(Text::words(Text::stripAccents($segment)));
        }

        return $candidates;
    }

    /**
     * @return array<string, true>
     */
    private function textCandidates(string $text): array
    {
        return $this->wordJoins(Text::words(Text::stripAccents($text)));
    }

    /**
     * @param list<string> $words
     * @return array<string, true>
     */
    private function wordJoins(array $words): array
    {
        $candidates = [];
        $count = count($words);

        for ($i = 0; $i < $count; $i++) {
            $joined = '';
            for ($j = $i; $j < $count && $j < $i + 4; $j++) {
                $joined .= mb_strtolower($words[$j]);
                $candidates[$joined] = true;
            }
        }

        return $candidates;
    }

    /**
     * @param array<string, true> $candidates
     * @param list<string> $keys
     */
    private function bestAffinity(array $candidates, array $keys): ?string
    {
        $best = null;

        foreach ($keys as $key) {
            if (mb_strlen($key) < self::MIN_AFFINITY_LENGTH) {
                continue;
            }

            $matches = isset($candidates[$key])
                || isset($candidates[$key . 's'])
                || isset($candidates[$key . 'es'])
                || (str_ends_with($key, 's') && isset($candidates[substr($key, 0, -1)]));

            if ($matches && ($best === null || mb_strlen($key) > mb_strlen($best))) {
                $best = $key;
            }
        }

        return $best;
    }

    /**
     * Clave con mayor puntuación positiva; los empates se resuelven alfabéticamente.
     *
     * @param array<string, int> $scores
     */
    private function bestKey(array $scores): ?string
    {
        $best = null;
        $bestScore = 0;

        foreach ($scores as $key => $score) {
            $key = (string) $key;
            if (
                $score > $bestScore
                || ($score === $bestScore && $score > 0 && $best !== null && strcmp($key, $best) < 0)
            ) {
                $best = $key;
                $bestScore = $score;
            }
        }

        return $best;
    }

    private function tryName(string $raw): ?ModuleName
    {
        try {
            return ModuleName::fromString($raw);
        } catch (InvalidValueException) {
            return null;
        }
    }
}
