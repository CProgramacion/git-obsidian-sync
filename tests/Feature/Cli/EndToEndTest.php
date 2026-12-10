<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;
use Tests\Support\CliRunner;
use Tests\Support\DemoProject;
use Tests\Support\GitFixtureBuilder;
use Tests\Support\MermaidSyntaxValidator;

/**
 * @return array{0: array<string, mixed>, 1: string}
 */
function splitNote(string $path): array
{
    $content = (string) file_get_contents($path);
    expect($content)->toStartWith("---\n");

    $end = strpos($content, "\n---\n", 4);
    expect($end)->not->toBeFalse();

    $frontmatter = Yaml::parse(substr($content, 4, (int) $end - 4));
    expect($frontmatter)->toBeArray();

    return [(array) $frontmatter, substr($content, (int) $end + 5)];
}

/**
 * @return array<string, string> ruta relativa => hash del contenido
 */
function vaultSnapshot(string $vault): array
{
    $snapshot = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vault, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file instanceof SplFileInfo && $file->isFile()) {
            $snapshot[substr($file->getPathname(), strlen($vault) + 1)] = hash_file(
                'sha256',
                $file->getPathname(),
            ) ?: '';
        }
    }
    ksort($snapshot);

    return $snapshot;
}

/**
 * @return array{0: GitFixtureBuilder, 1: string}
 */
function initializedDemo(): array
{
    $git = DemoProject::build();
    $vault = $git->root() . '/boveda';

    $init = CliRunner::run(['init', '--repo=' . $git->path(), '--vault=' . $vault], null, $git->environment());
    expect($init->exitCode)->toBe(0, $init->display());

    return [$git, $vault];
}

describe('git-obsidian (binario real sobre repositorios Git temporales)', function (): void {
    it('init crea .git-obsidian.json, prepara la bóveda y detecta los módulos', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            $config = json_decode(
                (string) file_get_contents($git->path() . '/.git-obsidian.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            expect($config['repository'])->toBe(str_replace('\\', '/', (string) realpath($git->path())))
                ->and($config['vault'])->toBe($vault)
                ->and($config['project'])->toBe('proyecto-demo')
                ->and($config['ignored_paths'])->toContain('vendor', 'node_modules', '.git')
                ->and($config['modules']['rules'])->toContain('app/Modules/{module}/**', 'src/features/{module}/**')
                ->and(is_dir($vault . '/Proyectos/proyecto-demo'))->toBeTrue()
                ->and(is_dir($vault . '/Borradores'))->toBeTrue()
                ->and((string) file_get_contents($git->path() . '/.git/info/exclude'))->toContain('.git-obsidian.json');
        } finally {
            $git->cleanup();
        }
    });

    it('sync documenta los módulos con YAML, inventario, Mermaid válido y WikiLinks', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            $sync = CliRunner::run(['sync'], $git->path(), $git->environment());
            [$frontmatter, $body] = splitNote($vault . '/Proyectos/proyecto-demo/Respel.md');

            expect($sync->exitCode)->toBe(0, $sync->display())
                ->and($sync->output)->toContain('Respel', 'Usuarios', 'creada')
                ->and($frontmatter)
                ->toHaveKeys(['title', 'project', 'module', 'status', 'last_sync', 'commits_count', 'tags'])
                ->and($frontmatter['title'])->toBe('Respel')
                ->and($frontmatter['project'])->toBe('proyecto-demo')
                ->and($frontmatter['module'])->toBe('Respel')
                ->and($frontmatter['status'])->toBe('activo')
                ->and($frontmatter['commits_count'])->toBe(6)
                ->and($frontmatter['tags'])->toContain('modulo', 'php', 'typescript', 'sql')
                ->and(DateTimeImmutable::createFromFormat(DATE_ATOM, (string) $frontmatter['last_sync']))
                ->not
                ->toBeFalse()
                ->and($body)->toContain('# Respel')
                ->and($body)->toContain('Gestión de residuos peligrosos (RESPEL)')
                ->and($body)->toContain('### `app/Modules/Respel/Http/RespelController.php`')
                ->and($body)->toContain('`store(Request $request): JsonResponse`')
                ->and($body)->toContain('Dependencias inyectadas: `RegistrarResiduoUseCase`, `ListarResiduosUseCase`')
                ->and($body)
                ->toContain('[[Clean Architecture]]', '[[SOLID]]', '[[Laravel]]', '[[React]]', '[[PostgreSQL]]')
                ->and(file_exists($vault . '/Proyectos/proyecto-demo/Usuarios.md'))->toBeTrue()
                ->and((string) file_get_contents($vault . '/Proyectos/proyecto-demo/_Indice.md'))
                ->toContain('[[Proyectos/proyecto-demo/Respel\|Respel]]');

            $blocks = MermaidSyntaxValidator::blocks($body);
            expect($blocks)->toHaveCount(1)
                ->and(MermaidSyntaxValidator::errors($blocks[0]))->toBe([])
                ->and($blocks[0])->toStartWith('flowchart TD')
                ->and($blocks[0])->toContain(
                    'n_RespelList -->|"GET"| n_GET_api_respel',
                    'n_GET_api_respel -->|"index"| n_RespelController',
                    'n_RespelController --> n_RegistrarResiduoUseCase',
                    'n_RegistrarResiduoUseCase --> n_ResiduoRepositoryInterface',
                    'n_PdoResiduoRepository -.->|"implementa"| n_ResiduoRepositoryInterface',
                    'n_PdoResiduoRepository --> n_tabla_respel_residuos',
                );
        } finally {
            $git->cleanup();
        }
    });

    it('sync es idempotente, respeta las notas manuales y se actualiza con nuevos commits', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            $note = $vault . '/Proyectos/proyecto-demo/Respel.md';
            CliRunner::run(['sync'], $git->path(), $git->environment());
            $first = vaultSnapshot($vault);

            $second = CliRunner::run(['sync', '--repo=' . $git->path()], null, $git->environment());
            expect($second->output)->toContain('sin cambios')
                ->and(vaultSnapshot($vault))->toBe($first);

            file_put_contents(
                $note,
                (string) file_get_contents($note) . "\nMis apuntes: revisar con el equipo ambiental.\n",
            );
            $withNotes = vaultSnapshot($vault);
            CliRunner::run(['sync'], $git->path(), $git->environment());
            expect(vaultSnapshot($vault))->toBe($withNotes);

            $git->appendToFile(DemoProject::RESPEL_ENTITY, "\n// nueva regla de redondeo\n")
                ->commit('fix(respel): redondea el peso a dos decimales');
            $third = CliRunner::run(['sync'], $git->path(), $git->environment());
            [$frontmatter, $body] = splitNote($note);

            expect($third->output)->toContain('actualizada')
                ->and($frontmatter['commits_count'])->toBe(7)
                ->and($body)->toContain('redondea el peso a dos decimales')
                ->and($body)->toContain('Mis apuntes: revisar con el equipo ambiental.')
                ->and(substr_count($body, '<!-- AUTO-GENERATED:START -->'))->toBe(1);
        } finally {
            $git->cleanup();
        }
    });

    it('sync filtra por módulo, rama y fecha', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            $git->branch('feature/certificados')
                ->writeFile(
                    'app/Modules/Certificados/Application/EmitirCertificadoUseCase.php',
                    "<?php\nnamespace App\\Modules\\Certificados\\Application;\nfinal class EmitirCertificadoUseCase "
                        . "{ public function execute(): void {} }\n",
                )
                ->commit('feat(certificados): emite certificados de disposición')
                ->checkout('main');

            $onlyModule = CliRunner::run(['sync', '--module=usuarios'], $git->path(), $git->environment());
            $branch = CliRunner::run(
                ['sync', '--branch=feature/certificados', '--module=Certificados'],
                $git->path(),
                $git->environment(),
            );
            $since = CliRunner::run(
                ['sync', '--since=' . DemoProject::currentMonday()->format('Y-m-d')],
                $git->path(),
                $git->environment(),
            );

            expect($onlyModule->output)->toContain('Usuarios')
                ->and($onlyModule->output)->not->toContain('Respel.md')
                ->and($branch->exitCode)->toBe(0, $branch->display())
                ->and((string) file_get_contents($vault . '/Proyectos/proyecto-demo/Certificados.md'))
                ->toContain('EmitirCertificadoUseCase')
                ->and($since->exitCode)->toBe(0)
                ->and(splitNote($vault . '/Proyectos/proyecto-demo/Usuarios.md')[0]['commits_count'])->toBe(1);
        } finally {
            $git->cleanup();
        }
    });

    it('audit genera el checklist por severidad en consola y en Obsidian y conserva las casillas', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            CliRunner::run(['sync'], $git->path(), $git->environment());
            $audit = CliRunner::run(['audit'], $git->path(), $git->environment());
            $note = $vault . '/Proyectos/proyecto-demo/Respel.md';
            [$frontmatter, $body] = splitNote($note);

            $consoleItems = array_values(
                array_filter(
                    explode("\n", $audit->output),
                    static fn (string $l): bool => str_starts_with($l, '- [ ] '),
                ),
            );
            $severities = array_map(static fn (string $l): string => explode(' ', $l)[3], $consoleItems);

            expect($audit->exitCode)->toBe(0, $audit->display())
                ->and($consoleItems)->not->toBeEmpty()
                ->and($severities)->toBe(array_merge(
                    array_filter($severities, static fn (string $s): bool => $s === 'CRÍTICA'),
                    array_filter($severities, static fn (string $s): bool => $s === 'ALTA'),
                    array_filter($severities, static fn (string $s): bool => $s === 'MEDIA'),
                    array_filter($severities, static fn (string $s): bool => $s === 'BAJA'),
                ))
                ->and($audit->output)
                ->toContain(
                    'Violación de capas',
                    'DB::table',
                    'RegistrarResiduoUseCase',
                    'FIXME',
                    'TODO',
                    '@deprecated',
                    'exportar()',
                )
                ->and($body)->toContain('## Radar de Deuda Técnica')
                ->and($body)->toContain('## Resumen funcional')
                ->and($body)
                ->toMatch(
                    '/- \[ \] 🔴 \*\*Crítica\*\* · Violación de capas: .*RespelController\.php:\d+.* '
                        . '\^debt-[0-9a-f]{8}/u',
                )
                ->and($frontmatter['debt_open'])->toBeGreaterThan(0)
                ->and($frontmatter['commits_count'])->toBe(6);

            $found = preg_match('/- \[ \] (🔵 \*\*Baja\*\* · Comentario pendiente: TODO.*)$/mu', $body, $todo);
            $todoLine = $todo[1] ?? '';
            expect($found)->toBe(1);
            file_put_contents(
                $note,
                str_replace('- [ ] ' . $todoLine, '- [x] ' . $todoLine, (string) file_get_contents($note)),
            );

            CliRunner::run(['audit'], $git->path(), $git->environment());
            [$after, $afterBody] = splitNote($note);

            expect($afterBody)->toContain('- [x] ' . $todoLine)
                ->and($after['debt_open'])->toBe($frontmatter['debt_open'] - 1);

            $snapshot = vaultSnapshot($vault);
            CliRunner::run(['audit'], $git->path(), $git->environment());
            expect(vaultSnapshot($vault))->toBe($snapshot);
        } finally {
            $git->cleanup();
        }
    });

    it('audit --fail-on devuelve código 1 si hay hallazgos de esa severidad', function (): void {
        [$git] = initializedDemo();
        try {
            $critical = CliRunner::run(['audit', '--fail-on=critica'], $git->path(), $git->environment());
            $module = CliRunner::run(
                ['audit', '--module=Usuarios', '--fail-on=critica'],
                $git->path(),
                $git->environment(),
            );

            expect($critical->exitCode)->toBe(1)
                ->and($critical->display())->toContain('Hay hallazgos de severidad crítica')
                ->and($module->exitCode)->toBe(0, $module->display())
                ->and($module->output)->toContain('del módulo Usuarios');
        } finally {
            $git->cleanup();
        }
    });

    it('report genera la bitácora semanal no técnica agrupada por día y módulo', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            $monday = DemoProject::currentMonday();
            $report = CliRunner::run(['report'], $git->path(), $git->environment());
            $path = $vault . '/Bitacoras/Reporte-' . $monday->format('Y-m-d') . '.md';
            [$frontmatter, $body] = splitNote($path);

            expect($report->exitCode)->toBe(0, $report->display())
                ->and($report->output)->toContain('Texto listo para copiar', 'Respel:')
                ->and($frontmatter['period_start'])->toBe($monday->format('Y-m-d'))
                ->and($frontmatter['period_end'])->toBe($monday->modify('+4 days')->format('Y-m-d'))
                ->and($frontmatter['tags'])->toBe(['bitacora', 'reporte-semanal'])
                ->and($body)->toContain('### Resumen ejecutivo')
                ->and($body)->toContain('se registraron **8 cambios** en **3 módulos** (Respel, Usuarios y General)')
                ->and($body)->toContain('#### Lunes')
                ->and($body)->toContain('Nueva funcionalidad: agrega registro de residuos peligrosos.')
                ->and($body)->toContain('Corrección: corrige el cálculo del peso total.')
                ->and($body)->toContain('```text')
                ->and($body)->not->toContain('crea el registro de usuarios');

            $explicit = CliRunner::run(
                [
                    'report',
                    '--from=' . $monday->modify('-21 days')->format('Y-m-d'),
                    '--to=' . $monday->modify('-17 days')->format('Y-m-d'),
                ],
                $git->path(),
                $git->environment(),
            );
            expect($explicit->exitCode)->toBe(0)
                ->and($explicit->output)->toContain('crea el registro de usuarios');
        } finally {
            $git->cleanup();
        }
    });

    it('inbox limpia, estructura, enlaza y mueve las notas de Borradores/ e Inbox/', function (): void {
        [$git, $vault] = initializedDemo();
        try {
            file_put_contents($vault . '/Borradores/reunion arquitectura.md', DemoProject::draftWithFlows());
            file_put_contents($vault . '/Inbox/ideas.md', DemoProject::simpleDraft());

            $inbox = CliRunner::run(['inbox', '--vault=' . $vault]);
            [$frontmatter, $body] = splitNote($vault . '/Notas-Procesadas/Reunión de arquitectura.md');

            expect($inbox->exitCode)->toBe(0, $inbox->display())
                ->and($inbox->output)->toContain('2 de 2 notas procesadas')
                ->and($frontmatter['title'])->toBe('Reunión de arquitectura')
                ->and($frontmatter['status'])->toBe('procesada')
                ->and($frontmatter['tags'])
                ->toContain('clean-architecture', 'solid', 'laravel', 'react', 'postgresql', 'poo', 'nota-procesada')
                ->and($body)
                ->toContain(
                    '[[Clean Architecture|arquitectura limpia]]',
                    '[[SOLID]]',
                    '[[Laravel]]',
                    '[[React]]',
                    '[[PostgreSQL|postgres]]',
                    '[[POO]]',
                )
                ->and($body)->toContain("## Flujo de registro\n\n1. El usuario envía el formulario")
                ->and($body)
                ->toContain("## Pendientes\n\n- [ ] revisar [[POO]] en las entidades\n- [x] documentar el flujo")
                ->and($body)->toContain('// laravel no se enlaza dentro del código')
                ->and(glob($vault . '/Borradores/*.md'))->toBe([])
                ->and(glob($vault . '/Inbox/*.md'))->toBe([])
                ->and(glob($vault . '/.git-obsidian/borradores-originales/*/*.md'))->toHaveCount(2)
                ->and(splitNote($vault . '/Notas-Procesadas/Ideas.md')[0]['tags'])
                ->toBe(['ideas', 'typescript', 'docker', 'nota-procesada']);

            $diagrams = MermaidSyntaxValidator::blocks($body);
            expect($diagrams)->toHaveCount(2);
            foreach ($diagrams as $diagram) {
                expect(MermaidSyntaxValidator::errors($diagram))->toBe([]);
            }

            $empty = CliRunner::run(['inbox'], $git->path(), $git->environment());
            expect($empty->output)->toContain('No hay notas pendientes');
        } finally {
            $git->cleanup();
        }
    });
});
