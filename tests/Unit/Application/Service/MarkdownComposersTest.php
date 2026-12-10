<?php

declare(strict_types=1);

use App\Application\Config\ProjectConfig;
use App\Application\Dto\ModuleDocumentation;
use App\Application\Service\Markdown\DebtRadarComposer;
use App\Application\Service\Markdown\Markdown;
use App\Application\Service\Markdown\ModuleNoteComposer;
use App\Application\Service\Markdown\ProjectIndexComposer;
use App\Application\Service\Markdown\WeeklyReportComposer;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\Language;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Domain\Concept\ConceptCatalog;
use App\Domain\Debt\DebtCategory;
use App\Domain\Debt\DebtItem;
use App\Domain\Debt\DebtReport;
use App\Domain\Debt\DebtSeverity;
use App\Domain\Diagram\ArchitectureMapBuilder;
use App\Domain\Git\ChangeType;
use App\Domain\Git\Commit;
use App\Domain\Git\CommitHash;
use App\Domain\Git\FileChange;
use App\Domain\Module\ModuleGroupingPolicy;
use App\Domain\Module\ModuleResolver;
use App\Domain\Report\WeeklyReport;
use App\Domain\Time\DateRange;
use Tests\Support\MermaidSyntaxValidator;

describe('Markdown', function (): void {
    it('escapa código, celdas y sintaxis accidental de Obsidian', function (): void {
        expect(Markdown::code('a`b'))->toBe('`` a`b ``')
            ->and(Markdown::code('x'))->toBe('`x`')
            ->and(Markdown::cell("a|b\nc"))->toBe('a\|b c')
            ->and(Markdown::inline('ver [[Nota]] y #etiqueta pero no #123'))
            ->toBe('ver \[\[Nota\]\] y \#etiqueta pero no #123')
            ->and(Markdown::sentence('hola'))->toBe('hola.')
            ->and(Markdown::sentence('¿listo?'))->toBe('¿listo?')
            ->and(Markdown::table(['A', 'B'], [['1', '2']]))->toBe("| A | B |\n| --- | --- |\n| 1 | 2 |")
            ->and(Markdown::callout('info', 'T', ['x', '']))->toBe("> [!info] T\n> x\n>");
    });
});

describe('DebtRadarComposer', function (): void {
    it('genera un checklist ordenado con IDs de bloque y conserva casillas marcadas', function (): void {
        $low = new DebtItem(DebtCategory::PendingMarker, DebtSeverity::Low, 'a.php', 3, 'TODO «x»', 'Resuélvelo.');
        $critical = new DebtItem(
            DebtCategory::LayerViolation,
            DebtSeverity::Critical,
            'c.php',
            9,
            'SQL en controlador',
            'Muévelo.',
        );
        $report = DebtReport::fromItems([$low, $critical]);

        $markdown = (new DebtRadarComposer())->compose($report, 'todo', [$low->blockId()]);
        $lines = explode("\n", $markdown);
        $tasks = array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, '- [')));

        expect($lines[0])->toBe('## Radar de Deuda Técnica')
            ->and($markdown)->toContain('[!warning] 2 hallazgos · 🔴 1 crítica · 🔵 1 baja')
            ->and($markdown)
            ->toContain(
                '- [ ] 🔴 **Crítica** · Violación de capas: SQL en controlador `c.php:9` — _Muévelo._ ^'
                    . $critical->blockId(),
            )
            ->and($markdown)
            ->toContain(
                '- [x] 🔵 **Baja** · Comentario pendiente: TODO «x» `a.php:3` — _Resuélvelo._ ^' . $low->blockId(),
            )
            ->and($tasks[0] ?? '')->toContain('Crítica')
            ->and($tasks[1] ?? '')->toContain('Baja');
    });

    it('celebra la ausencia de deuda', function (): void {
        expect(
            (new DebtRadarComposer())->compose(DebtReport::empty(), 'todo'),
        )->toContain('[!success] Sin deuda técnica detectada');
    });
});

describe('ModuleNoteComposer y ProjectIndexComposer', function (): void {
    it('redacta la nota del módulo con frontmatter, secciones y Mermaid válido', function (): void {
        $config = ProjectConfig::defaults('/r/demo', '/v');
        $commit = new Commit(
            CommitHash::fromString('abcdef1'),
            'Ana',
            'a@x.io',
            new DateTimeImmutable('2026-12-08T10:00:00+00:00'),
            'feat(respel): agrega registro de residuos',
            '',
            [new FileChange('app/Modules/Respel/Application/RegistrarUseCase.php', ChangeType::Added)],
        );
        $grouping = (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([$commit]);
        $module = $grouping->find('Respel') ?? throw new LogicException('Falta el módulo Respel.');

        $useCase = new TypeDefinition(
            'RegistrarUseCase',
            'App\\Respel\\RegistrarUseCase',
            TypeKind::ClassType,
            methods: [
                new MethodInfo('execute', Visibility::Public, ['int $id'], 'void', summary: 'Registra un residuo'),
            ],
            dependencies: ['App\\Respel\\Repo'],
        );
        $path = 'app/Modules/Respel/Application/RegistrarUseCase.php';
        $files = [new FileAnalysis($path, Language::Php, 'App\\Respel', types: [$useCase])];

        $note = (new ModuleNoteComposer())->compose(new ModuleDocumentation(
            $config,
            $module,
            'Proyectos/demo/Respel.md',
            'main',
            $files,
            [],
            (new ArchitectureMapBuilder())->build($files),
            [ConceptCatalog::get(ConceptCatalog::SOLID)],
        ), new DateTimeImmutable('2026-12-10T12:00:00+00:00'));

        $content = $note->section(ModuleNoteComposer::SECTION_KEY)->content ?? '';

        expect($note->frontmatter)->toMatchArray([
            'title' => 'Respel',
            'project' => 'demo',
            'module' => 'Respel',
            'status' => 'activo',
            'last_sync' => '2026-12-10T12:00:00+00:00',
            'commits_count' => 1,
            'branch' => 'main',
        ])->and($note->frontmatter['tags'])->toBe(['modulo', 'proyecto/demo', 'php'])
            ->and($note->volatileKeys)->toBe(['last_sync'])
            ->and($content)
            ->toContain(
                '## Resumen funcional',
                '## Inventario técnico',
                '## Mapa de arquitectura',
                '## Conceptos relacionados',
                '## Cambios recientes',
            )
            ->and($content)->toContain('`execute(int $id): void` — Registra un residuo.')
            ->and($content)->toContain('[[SOLID]]')
            ->and($content)->toContain('Funcionalidades incorporadas según el historial: agrega registro de residuos');

        foreach (MermaidSyntaxValidator::blocks($content) as $block) {
            expect(MermaidSyntaxValidator::errors($block))->toBe([]);
        }

        $index = (new ProjectIndexComposer())->compose($config, $grouping, new DateTimeImmutable('2026-12-10'), 'main');
        expect($index->path)->toBe('Proyectos/demo/_Indice.md')
            ->and($index->section(ProjectIndexComposer::SECTION_KEY)?->content)
            ->toContain('[[Proyectos/demo/Respel\|Respel]]');
    });
});

describe('WeeklyReportComposer', function (): void {
    it('redacta un resumen no técnico con detalle diario y texto para copiar', function (): void {
        $commits = [
            new Commit(
                CommitHash::fromString('aaaaaaa'),
                'Ana',
                'a@x.io',
                new DateTimeImmutable('2026-12-07T09:00:00+00:00'),
                'feat(respel): agrega registro',
                '',
                [new FileChange('app/Modules/Respel/A.php', ChangeType::Added)],
            ),
            new Commit(
                CommitHash::fromString('bbbbbbb'),
                'Ana',
                'a@x.io',
                new DateTimeImmutable('2026-12-08T09:00:00+00:00'),
                'fix(respel)!: corrige peso',
                '',
                [new FileChange('app/Modules/Respel/A.php', ChangeType::Modified)],
            ),
            new Commit(
                CommitHash::fromString('ccccccc'),
                'Ana',
                'a@x.io',
                new DateTimeImmutable('2026-12-08T10:00:00+00:00'),
                'wip',
                '',
                [new FileChange('app/Modules/Respel/A.php', ChangeType::Modified)],
            ),
        ];
        $range = DateRange::fromStrings('2026-12-07', '2026-12-11', new DateTimeZone('UTC'));
        $report = WeeklyReport::build(
            'demo',
            $range,
            $commits,
            (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group($commits),
        );
        $config = ProjectConfig::defaults('/r/demo', '/v');
        $composer = new WeeklyReportComposer();

        $note = $composer->compose($config, $report, new DateTimeImmutable('2026-12-10'));
        $content = $note->section('reporte-demo')->content ?? '';

        expect($note->path)->toBe('Bitacoras/Reporte-2026-12-07.md')
            ->and($note->title)->toBe('Reporte de avance: 7 al 11 de diciembre de 2026')
            ->and($note->frontmatter['period_start'])->toBe('2026-12-07')
            ->and($content)
            ->toContain(
                'Entre el lunes 7 y el viernes 11 de diciembre de 2026 se registraron **3 cambios** en **1 módulo** '
                    . '(Respel).',
            )
            ->and($content)->toContain('Se incorporó **1 nueva funcionalidad**, se resolvió **1 incidencia**')
            ->and($content)
            ->toContain(
                "#### Martes 8 de diciembre\n\n- **Respel**\n  - Corrección: corrige peso. **(cambio "
                    . "importante)**\n  - Ajustes menores (1 cambio).",
            )
            ->and($content)->toContain("#### Viernes 11 de diciembre\n\n_Sin actividad registrada._")
            ->and($composer->plainText($report))
            ->toBe("7 al 11 de diciembre de 2026 – demo\n- Respel: agrega registro; corrige peso; 1 ajuste menor.");
    });

    it('describe periodos sin actividad', function (): void {
        $range = DateRange::fromStrings('2026-12-07', '2026-12-11', new DateTimeZone('UTC'));
        $report = WeeklyReport::build(
            'demo',
            $range,
            [],
            (new ModuleResolver(ModuleGroupingPolicy::defaults()))->group([]),
        );
        $composer = new WeeklyReportComposer();

        expect($composer->executiveSummary($report))->toContain('no se registraron cambios')
            ->and($composer->plainText($report))->toContain('Sin cambios registrados');
    });
});
