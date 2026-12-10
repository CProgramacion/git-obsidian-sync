# Registro de decisiones de diseño

Decisiones tomadas durante la construcción de `git-obsidian-sync`, en formato ADR resumido
(contexto → decisión → consecuencias). Todas siguen SOLID y la regla de dependencias de Clean Architecture.

---

## ADR-01 · Clean Architecture en cuatro capas con puertos en la aplicación

**Contexto.** La herramienta mezcla tres tecnologías volátiles (Git, análisis de código y una bóveda de Markdown)
con reglas de negocio estables (qué es un módulo, qué es deuda técnica, cómo se redacta un reporte).

**Decisión.** `Domain` (entidades, value objects, servicios e interfaces de dominio como `DebtRule`) no depende de
nada; `Application` define los puertos (`GitRepositoryInterface`, `VaultWriterInterface`,
`VaultReaderInterface`, `CodeAnalyzerInterface`, `ConfigRepositoryInterface`, `ClockInterface`,
`ProgressReporterInterface`) y los casos de uso; `Infrastructure` implementa los puertos; `Presentation` solo
traduce la línea de comandos.

**Consecuencias.** Los casos de uso se prueban con dobles en memoria y sin procesos externos. Las reglas se
verifican con tests de arquitectura de Pest y con una verificación textual adicional (sin `use Symfony…`, sin E/S
en dominio ni aplicación). Se separó `VaultReaderInterface` de `VaultWriterInterface` (ISP): `sync` y `report`
solo escriben; `audit` e `inbox` también leen.

## ADR-02 · Raíz de composición manual, sin contenedor de dependencias

**Decisión.** `Presentation\Cli\ApplicationFactory` construye el grafo de objetos a mano.

**Consecuencias.** El grafo es pequeño y queda explícito; no se añade otra dependencia. Los servicios de dominio
sin estado (clasificador de capas, compositores de Markdown) se inyectan con valores por defecto
(`new` en parámetros, PHP 8.1+) para mantener constructores cortos.

## ADR-03 · PHP 8.2 como plataforma mínima

**Contexto.** El objetivo es PHP 8.2+, pero el entorno de construcción tenía PHP 8.3.

**Decisión.** `config.platform.php = 8.2.0` en `composer.json` y `phpVersion: 80200` en PHPStan. Por eso se usa
Pest 3 (Pest 4 exige PHP 8.3) y Symfony 7.4 LTS, y no se usan características de PHP 8.3 (constantes tipadas,
`#[\Override]`, `json_validate`).

**Consecuencias.** El `composer.lock` es instalable en cualquier PHP ≥ 8.2. La CI prueba 8.2, 8.3 y 8.4.

## ADR-04 · Git como proceso externo, con salida delimitada por NUL

**Decisión.** `ProcessGitRepository` ejecuta `git` con `symfony/process` y lista de argumentos (sin shell).
`git log -z --raw --numstat --no-renames` con separadores `\x1e`/`\x1f` permite leer cualquier nombre de archivo
(espacios, acentos) y mensajes multilínea en una sola pasada. Las revisiones se validan (no pueden empezar por
`-` ni contener `..`) y se usa `--end-of-options`, para impedir la inyección de opciones. `GIT_OPTIONAL_LOCKS=0`
evita competir por el índice cuando el hook corre en segundo plano.

**Consecuencias.** `sync --branch` lee los archivos de esa rama con `git show rama:ruta` (no del árbol de
trabajo); `audit` analiza el árbol de trabajo para incluir cambios sin confirmar. Se descubrió con los tests que
`git log --since=2026-12-01` usa la hora actual del día; las fechas sin hora se normalizan a `00:00:00`
(`--until` a `23:59:59`).

## ADR-05 · Agrupación de módulos en cascada

**Contexto.** Un módulo de Laravel suele repartirse entre `app/Http`, `app/Models`, `resources/views`, `routes` y
SQL; los commits son «dispersos».

**Decisión.** `ModuleResolver` aplica, en orden: reglas de ruta con `{module}` (y, si no casan, la primera carpeta
no técnica), scopes de Conventional Commits y prefijos `Modulo:`, co-cambio (los archivos heredan el módulo de
los commits que los tocaron), afinidad de nombres (archivo, carpeta o mensaje) y, por último, un módulo de
respaldo opcional. Los nombres se normalizan (`respel` = `Respel` = `RESPEL`) y el algoritmo es determinista.

**Consecuencias.** Funciona en monolitos modulares, en Laravel clásico (gracias a scopes, co-cambio y afinidad) y
en proyectos con carpetas por feature. Los archivos sin mayoría clara se marcan como transversales en lugar de
contaminar varias notas. Los prefijos que parecen tipos (`Update:`) o scopes técnicos (`deps`, `ci`) se ignoran.

## ADR-06 · AST para PHP, expresiones regulares con enmascarado para TypeScript/JavaScript y SQL

**Decisión.** PHP se analiza con `nikic/php-parser` (clases, namespaces, métodos, visibilidad, `use`, inyección por
constructor, referencias, complejidad ciclomática, rutas de Laravel/Symfony, `DB::`, `Schema::`, PDO y SQL
literal). TypeScript/React, JavaScript y SQL usan un analizador secundario por expresiones regulares que antes
**enmascara comentarios y cadenas** conservando los offsets, para no detectar estructuras dentro de ellos. Las
vistas Blade se analizan por regex porque no son PHP puro.

**Consecuencias.** Sin dependencias de Node. Los marcadores solo se reconocen en MAYÚSCULAS para no confundir el
«todo» del español con `TODO`. Un archivo PHP inválido no detiene la sincronización: se documenta el error.

## ADR-07 · Capas y responsabilidades por convención; resumen funcional heurístico

**Decisión.** `LayerClassifier` asigna capas por sufijo (`Controller`, `UseCase`, `Repository`…), herencia
(Eloquent, migraciones, comandos de consola) y carpetas (`Domain/`, `Application/`…). `ResponsibilityInferrer`
redacta la responsabilidad de cada pieza con el docblock o, si no lo hay, con plantillas por convención. El
resumen funcional combina el `README.md` del módulo, docblocks, casos de uso, endpoints, tablas y commits
`feat`/`fix`.

**Consecuencias.** Resultados deterministas y explicables, sin llamadas a servicios externos ni IA.

## ADR-08 · `MermaidDiagram` como value object que garantiza diagramas válidos

**Decisión.** El diagrama solo se construye con `withSubgraph`/`withNode`/`withEdge` inmutables: las aristas
exigen nodos existentes, los IDs llevan prefijo (`n_`, `sg_`) y se sanean a `[A-Za-z0-9_]` (evita `end`, `graph` y
los conectores `o`/`x`), todas las etiquetas van entrecomilladas y escapadas con entidades de Mermaid (`#quot;`,
`#lt;`, `#gt;`, `#35;`, `#amp;`, `#124;`, `#96;`). Se aceptan «pistas» de ID legibles (`n_RespelController`).

**Consecuencias.** Los diagramas generados (incluido un caso hostil con comillas, HTML y palabras reservadas) se
validaron con el parser y el renderizador reales de Mermaid 11 en Chromium; el script queda en `tools/mermaid/`.
Los tests usan además un validador estructural en PHP que corre en cualquier máquina.

## ADR-09 · Bloques AUTO-GENERATED con clave de sección, escritura atómica e idempotencia real

**Decisión.** Cada bloque generado es:

```markdown
<!-- AUTO-GENERATED:START -->
<!-- seccion: documentacion -->
…
<!-- AUTO-GENERATED:END -->
```

La línea `seccion` permite que `sync` (`documentacion`), `audit` (`radar-deuda`) y `report` (`reporte-<proyecto>`)
mantengan bloques distintos de la misma nota sin pisarse. El escritor:

- reemplaza solo los bloques indicados y añade los nuevos tras el último existente;
- ignora marcadores dentro de bloques de código;
- devuelve **conflicto** y no toca la nota si los marcadores están desbalanceados o el YAML es inválido;
- fusiona el frontmatter: actualiza las claves gestionadas, conserva las añadidas por el usuario y une listas
  como `tags`;
- compara ignorando claves volátiles (`last_sync`, `last_audit`, `generated_at`): si nada cambió, **no reescribe
  el archivo** (idempotencia byte a byte);
- escribe con archivo temporal + `rename` para no dejar notas a medias si el proceso se interrumpe.

**Consecuencias.** Ejecutar `sync` dos veces deja la bóveda idéntica; las notas manuales sobreviven siempre.

## ADR-10 · Deuda técnica con reglas Strategy e IDs de bloque de Obsidian

**Decisión.** Cada regla implementa `DebtRule` (OCP: añadir una regla no modifica el auditor). Cada hallazgo
tiene un ID estable (hash de categoría, archivo, símbolo y huella, **sin el número de línea**) que se escribe como
ID de bloque de Obsidian (`^debt-1a2b3c4d`). Antes de reescribir el radar se leen las casillas marcadas `[x]` y se
conservan. El alcance por defecto son los archivos modificados en los últimos 30 días más los cambios sin
confirmar (`--all` audita todo).

**Consecuencias.** El checklist es realmente interactivo y los ítems se pueden enlazar
(`[[Respel#^debt-1a2b3c4d]]`). `--fail-on` permite usar `audit` en CI. Los hallazgos fuera de módulos van a
`_Indice.md`.

## ADR-11 · Reporte semanal no técnico

**Decisión.** Por defecto se reporta de lunes a viernes de la semana actual y la nota se llama como el lunes
(`Reporte-2026-12-07.md`), así que regenerar el reporte durante la semana actualiza la misma nota. Se leen todas
las ramas locales (`--branches`, sin remotas ni stash) con 90 días de contexto para agrupar bien los módulos, y se
filtra por **fecha de autor** (un rebase no mueve el trabajo de día). Los tipos de commit se traducen a lenguaje de
negocio y los commits sin valor informativo (`wip`, `fixup!`) se resumen como «ajustes menores».

**Consecuencias.** Varios proyectos pueden compartir la nota semanal (una sección por proyecto). Los días hábiles
sin actividad se muestran explícitamente en periodos de hasta una semana.

## ADR-12 · Inbox seguro y enlaces canónicos con alias

**Decisión.** Los conceptos tienen un nombre canónico (la nota destino) y sinónimos: «arquitectura limpia» se
enlaza como `[[Clean Architecture|arquitectura limpia]]`, manteniendo el texto original y un único nodo en el grafo
de Obsidian. Solo se enlaza la primera aparición; nunca dentro de código, enlaces, URLs, HTML o encabezados; en
tablas se escapa la barra del alias. Los flujos se detectan en cadenas de flechas (`A -> B -> C`) y en listas
numeradas precedidas de «flujo», «proceso», «pasos»… El borrador original no se borra: se mueve a
`.git-obsidian/borradores-originales/<fecha>/` (carpeta oculta para Obsidian).

**Consecuencias.** Procesar el inbox nunca pierde información y la nota resultante es predecible.

## ADR-13 · Configuración por repositorio, ignorada localmente

**Decisión.** `.git-obsidian.json` vive en la raíz del repositorio (lo necesita el hook) y `init` lo añade a
`.git/info/exclude`, porque contiene rutas absolutas de la máquina del usuario. Las opciones de la línea de comandos
siempre ganan al archivo; `--vault=~/…` se expande aunque el shell no lo haga.

## ADR-14 · Hook post-commit en segundo plano e idempotente

**Decisión.** Los instaladores escriben un bloque `# >>> git-obsidian-sync >>>` … `# <<< git-obsidian-sync <<<` en el
hook de la carpeta que devuelve `git rev-parse --git-path hooks` (respeta `core.hooksPath`), conservando el
contenido previo. El sync corre en segundo plano con la entrada y salidas redirigidas (`</dev/null`, log en
`.git/git-obsidian.log`) para que Git no espere al proceso. En Windows el hook lo interpreta Git Bash: `install.ps1`
lo escribe con LF y sin BOM, y el propio `install.ps1` se guarda con BOM UTF-8 para que Windows PowerShell 5.1
muestre bien los acentos.

**Consecuencias.** El commit nunca se bloquea ni falla por la documentación; reinstalar no duplica nada y
`--remove-hook` / `-RemoveHook` deshace solo lo nuestro.

## ADR-15 · Calidad automatizada y PSR-12 verificable

**Decisión.** Además de Pest y PHPStan (nivel 8 sobre `src/`, `tests/` y `bin/`), se añadió
`squizlabs/php_codesniffer` como dependencia de desarrollo para **verificar** PSR-12 (0 errores y 0 advertencias,
incluido el límite blando de 120 caracteres). Los hashes usan `sha256` en lugar de `sha1`/`md5` para cumplir el
preset de seguridad de Pest. No se usan `@phpstan-ignore` ni baselines.

**Consecuencias.** `composer qa` ejecuta las tres herramientas; la CI de GitHub Actions las repite en PHP 8.2–8.4
(con PowerShell para el test del instalador de Windows).

## ADR-16 · Zona horaria explícita para los reportes

**Decisión.** Si `php.ini` no define `date.timezone`, el binario usa `GIT_OBSIDIAN_TZ`, `TZ`, `/etc/timezone` o el
destino de `/etc/localtime`.

**Consecuencias.** Un commit hecho a las 23:00 en Bogotá no aparece al día siguiente en el reporte.

## ADR-17 · Decisiones forzadas por el entorno de construcción

- **Repositorio de GitHub.** La sesión de construcción solo puede operar sobre repositorios ya configurados: la API
  rechazó `gh repo create` («sessions are bound to their configured repositories») y el repositorio
  `CProgramacion/git-obsidian-sync` no existía. Se siguió la instrucción alternativa: trabajo local en `main` con
  `origin` ya configurado, listo para `git push -u origin main`.
- **Descargas de Composer.** El proxy del entorno bloqueaba los zips de `api.github.com`, pero permitía `git clone`;
  las dependencias se instalaron con `--prefer-source` y `phpstan/phpstan` (que solo se publica como zip) se
  empaquetó desde su repositorio con `git archive` en la caché de Composer. El `composer.lock` es el estándar: en
  cualquier otra máquina `composer install` descarga los dists normalmente.
- **Identidad de Git.** Ya existía una identidad global configurada, así que no se modificó (la instrucción era
  configurarla solo si estaba vacía).
