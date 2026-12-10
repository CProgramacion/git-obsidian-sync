<?php

declare(strict_types=1);

namespace App\Domain\Debt;

/**
 * Índice de los tests del proyecto para saber si una clase o componente tiene un test que lo cubra.
 *
 * Un símbolo se considera cubierto si existe un archivo de test con su nombre (RespelTest.php,
 * Respel.test.tsx, Respel.spec.ts) o si algún test lo menciona como identificador.
 */
final readonly class TestIndex
{
    public const DEFAULT_DIRECTORIES = ['tests', 'test', '__tests__', 'spec'];

    /**
     * @param array<string, true> $stems nombres de archivo de test en minúsculas
     * @param array<string, true> $identifiers identificadores que aparecen en los tests
     * @param list<string> $paths
     */
    public function __construct(
        private array $stems = [],
        private array $identifiers = [],
        private array $paths = [],
    ) {
    }

    /**
     * @param array<string, string> $testFiles ruta => contenido
     */
    public static function fromFiles(array $testFiles): self
    {
        $stems = [];
        $identifiers = [];

        foreach ($testFiles as $path => $contents) {
            $parts = explode('/', str_replace('\\', '/', (string) $path));
            $file = mb_strtolower((string) end($parts));
            $stems[preg_replace('/\.(php|[cm]?[jt]sx?)$/', '', $file) ?? $file] = true;

            if (preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', $contents, $matches) > 0) {
                foreach ($matches[0] as $identifier) {
                    $identifiers[$identifier] = true;
                }
            }
        }

        return new self($stems, $identifiers, array_map('strval', array_keys($testFiles)));
    }

    /**
     * @param list<string> $directories
     */
    public static function isTestPath(string $path, array $directories = self::DEFAULT_DIRECTORIES): bool
    {
        $normalized = '/' . ltrim(str_replace('\\', '/', $path), '/');
        $lower = mb_strtolower($normalized);

        foreach ($directories as $directory) {
            $directory = mb_strtolower(trim(str_replace('\\', '/', $directory), '/'));
            if ($directory !== '' && str_contains($lower, '/' . $directory . '/')) {
                return true;
            }
        }

        return preg_match('/(\.test|\.spec)\.[cm]?[jt]sx?$/', $lower) === 1
            || preg_match('/Test\.php$/', $normalized) === 1;
    }

    public function covers(string $symbol): bool
    {
        $lower = mb_strtolower($symbol);

        return isset($this->stems[$lower . 'test'])
            || isset($this->stems[$lower . '.test'])
            || isset($this->stems[$lower . '.spec'])
            || isset($this->stems[$lower . 'tests'])
            || isset($this->identifiers[$symbol]);
    }

    public function count(): int
    {
        return count($this->paths);
    }
}
