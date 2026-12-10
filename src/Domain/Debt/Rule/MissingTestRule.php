<?php

declare(strict_types=1);

namespace App\Domain\Debt\Rule;

use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Layer;
use App\Domain\Code\LayerClassifier;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\TypeKind;
use App\Domain\Debt\AuditContext;
use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtRule;
use App\Domain\Debt\DebtSeverity;

/**
 * Clases (en especial casos de uso) y componentes sin un test que los cubra.
 */
final readonly class MissingTestRule implements DebtRule
{
    private const SKIPPED_SUFFIXES = [
        'Exception', 'Migration', 'Seeder', 'Factory', 'ServiceProvider', 'Provider', 'Request', 'Resource',
        'Kernel', 'Test', 'TestCase', 'Dto', 'DTO', 'Data', 'Event', 'Mail', 'Notification',
    ];

    private const IGNORED_LAYERS = [Layer::Test, Layer::Config, Layer::Database, Layer::Endpoint];

    public function __construct(private LayerClassifier $classifier = new LayerClassifier())
    {
    }

    public function evaluate(FileAnalysis $file, AuditContext $context): array
    {
        if (in_array($this->classifier->classifyFile($file), self::IGNORED_LAYERS, true)) {
            return [];
        }

        $items = [];

        foreach ($file->types as $type) {
            if ($type->kind !== TypeKind::ClassType || $type->isAbstract || $this->isSkipped($type->name)) {
                continue;
            }

            $publicMethods = $type->publicMethods();
            if ($publicMethods === [] || $context->tests->covers($type->name)) {
                continue;
            }

            $layer = $this->classifier->classifyType($type, $file->path);
            if (in_array($layer, self::IGNORED_LAYERS, true)) {
                continue;
            }

            $isUseCase = $layer === Layer::UseCase;
            $methods = array_map(
                static fn (MethodInfo $m): string => $m->name . '()',
                array_slice($publicMethods, 0, 3),
            );

            $items[] = new DebtItem(
                DebtCategory::MissingTest,
                match ($layer) {
                    Layer::UseCase => DebtSeverity::High,
                    Layer::Domain, Layer::Controller, Layer::Repository => DebtSeverity::Medium,
                    default => DebtSeverity::Low,
                },
                $file->path,
                $type->startLine,
                sprintf(
                    '%s `%s` no tiene un test correspondiente.',
                    $isUseCase ? 'El caso de uso' : 'La clase',
                    $type->name,
                ),
                sprintf('Crea `%sTest` que cubra %s.', $type->name, implode(', ', $methods)),
                $type->name,
                'sin-test',
            );
        }

        foreach ($file->functions as $function) {
            if (!$function->component && !$function->hook) {
                continue;
            }

            if ($context->tests->covers($function->name) || $context->tests->covers($file->stem())) {
                continue;
            }

            $items[] = new DebtItem(
                DebtCategory::MissingTest,
                DebtSeverity::Low,
                $file->path,
                $function->startLine,
                sprintf('%s `%s` no tiene test.', $function->hook ? 'El hook' : 'El componente', $function->name),
                sprintf(
                    'Crea `%s.test.%s` con Testing Library para cubrir su comportamiento.',
                    $file->stem(),
                    pathinfo($file->path, PATHINFO_EXTENSION) ?: 'tsx',
                ),
                $function->name,
                'sin-test',
            );
        }

        return $items;
    }

    private function isSkipped(string $name): bool
    {
        foreach (self::SKIPPED_SUFFIXES as $suffix) {
            if (str_ends_with($name, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
