<?php

declare(strict_types=1);

namespace App\Domain\Debt\Rule;

use App\Domain\Code\DataAccess;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Layer;
use App\Domain\Code\LayerClassifier;
use App\Domain\Debt\AuditContext;
use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtRule;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Shared\Text;

/**
 * Violaciones de capas:
 * - consultas a base de datos (DB::, SQL literal, PDO) en controladores o vistas;
 * - SQL directo en casos de uso;
 * - controladores que dependen de repositorios saltándose la capa de casos de uso;
 * - dominio (carpeta Domain/) que importa frameworks o infraestructura.
 */
final readonly class LayerViolationRule implements DebtRule
{
    private const FORBIDDEN_IN_DOMAIN = [
        'Illuminate\\', 'Symfony\\', 'Doctrine\\', 'App\\Infrastructure\\', 'App\\Http\\', 'PDO',
    ];

    public function __construct(private LayerClassifier $classifier = new LayerClassifier())
    {
    }

    public function evaluate(FileAnalysis $file, AuditContext $context): array
    {
        $layer = $this->classifier->classifyFile($file);
        $queries = array_values(
            array_filter($file->dataAccesses, static fn (DataAccess $a): bool => $a->kind->isQuery()),
        );

        return [
            ...$this->databaseAccess($file, $layer, $queries),
            ...$this->repositoryShortcut($file, $layer),
            ...$this->impureDomain($file, $layer),
        ];
    }

    /**
     * @param list<DataAccess> $queries
     * @return list<DebtItem>
     */
    private function databaseAccess(FileAnalysis $file, Layer $layer, array $queries): array
    {
        if (
            $queries === []
            || !in_array($layer, [Layer::Controller, Layer::View, Layer::UseCase, Layer::Domain], true)
        ) {
            return [];
        }

        $byKind = [];
        foreach ($queries as $access) {
            $byKind[$access->kind->value][] = $access;
        }

        $items = [];
        foreach ($byKind as $accesses) {
            $first = $accesses[0];
            $lines = array_map(static fn (DataAccess $a): string => (string) $a->line, $accesses);
            $where = match ($layer) {
                Layer::Controller => 'un controlador',
                Layer::View => 'una vista',
                Layer::UseCase => 'un caso de uso',
                default => 'el dominio',
            };

            $items[] = new DebtItem(
                DebtCategory::LayerViolation,
                in_array($layer, [Layer::Controller, Layer::View], true) ? DebtSeverity::Critical : DebtSeverity::High,
                $file->path,
                $first->line,
                sprintf(
                    '%s en %s (%s %s): `%s`.',
                    Text::ucfirst($first->kind->label()),
                    $where,
                    Text::pluralize(count($lines), 'línea', 'líneas'),
                    implode(', ', $lines),
                    Text::truncate($first->snippet, 70),
                ),
                'Mueve la consulta a un repositorio e inyéctalo en un caso de uso; el controlador solo debe '
                    . 'orquestar.',
                null,
                'acceso-bd|' . $first->kind->value,
            );
        }

        return $items;
    }

    /**
     * @return list<DebtItem>
     */
    private function repositoryShortcut(FileAnalysis $file, Layer $layer): array
    {
        if ($layer !== Layer::Controller) {
            return [];
        }

        $items = [];
        foreach ($file->types as $type) {
            foreach (array_unique([...$type->dependencies, ...$type->references]) as $dependency) {
                $parts = explode('\\', $dependency);
                $short = (string) end($parts);

                if (!str_ends_with($short, 'Repository') && !str_ends_with($short, 'RepositoryInterface')) {
                    continue;
                }

                $items[] = new DebtItem(
                    DebtCategory::LayerViolation,
                    DebtSeverity::Medium,
                    $file->path,
                    $type->startLine,
                    sprintf(
                        '`%s` depende directamente de `%s`, saltándose la capa de casos de uso.',
                        $type->name,
                        $short,
                    ),
                    'Introduce un caso de uso que encapsule la operación y que sea quien use el repositorio.',
                    $type->name,
                    'atajo-repositorio|' . $short,
                );
            }
        }

        return $items;
    }

    /**
     * @return list<DebtItem>
     */
    private function impureDomain(FileAnalysis $file, Layer $layer): array
    {
        $segments = explode('/', str_replace('\\', '/', $file->path));
        array_pop($segments);

        if ($layer !== Layer::Domain || !in_array('Domain', $segments, true)) {
            return [];
        }

        foreach ($file->types as $type) {
            if ($this->classifier->isEloquentModel($type)) {
                return [];
            }
        }

        $items = [];
        foreach ($file->imports as $import) {
            foreach (self::FORBIDDEN_IN_DOMAIN as $forbidden) {
                if ($import === $forbidden || str_starts_with($import, $forbidden)) {
                    $items[] = new DebtItem(
                        DebtCategory::LayerViolation,
                        DebtSeverity::High,
                        $file->path,
                        null,
                        sprintf('El dominio importa `%s` (framework o infraestructura).', $import),
                        'Define un puerto (interfaz) en el dominio o la aplicación e implementa el detalle en '
                            . 'infraestructura.',
                        null,
                        'dominio-impuro|' . $import,
                    );
                    break;
                }
            }
        }

        return $items;
    }
}
