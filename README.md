# git-obsidian-sync

[![CI](https://github.com/CProgramacion/git-obsidian-sync/actions/workflows/ci.yml/badge.svg)](https://github.com/CProgramacion/git-obsidian-sync/actions/workflows/ci.yml)

CLI en PHP que conecta tus repositorios Git con una bóveda de [Obsidian](https://obsidian.md) para que la
documentación técnica **se escriba sola**:

- 📚 **`sync`** documenta cada módulo o feature: resumen funcional en español, inventario técnico archivo por
  archivo, **mapa de arquitectura vivo en Mermaid** y `[[WikiLinks]]` a conceptos como `[[Clean Architecture]]`.
- 🧭 **`audit`** levanta un **radar de deuda técnica** (tests ausentes, métodos largos o complejos, `TODO`/`FIXME`,
  violaciones de capas) como checklist interactivo ordenado por severidad.
- 🗓️ **`report`** redacta la **bitácora semanal** en lenguaje no técnico, agrupada por día y módulo, lista para
  copiar y pegar.
- 📥 **`inbox`** convierte tus notas crudas de `Borradores/` e `Inbox/` en notas limpias, estructuradas, enlazadas y
  con diagramas de los flujos que describas.
- ⚙️ **`init`** enlaza un repositorio con tu bóveda, y los instaladores dejan un **hook `post-commit`** que
  sincroniza en segundo plano tras cada `git commit`.

Todo es **idempotente**: solo se reescriben los bloques delimitados por `<!-- AUTO-GENERATED:START -->` y
`<!-- AUTO-GENERATED:END -->`. Lo que escribas fuera de esos marcadores —tus notas manuales— nunca se toca.

---

## Índice

1. [Requisitos](#requisitos)
2. [Instalación](#instalación)
3. [Primeros pasos](#primeros-pasos)
4. [Comandos](#comandos)
5. [Configuración (`.git-obsidian.json`)](#configuración-git-obsidianjson)
6. [Cómo se agrupan los módulos](#cómo-se-agrupan-los-módulos)
7. [Hook post-commit](#hook-post-commit)
8. [Arquitectura del proyecto](#arquitectura-del-proyecto)
9. [Desarrollo y calidad](#desarrollo-y-calidad)
10. [Limitaciones conocidas](#limitaciones-conocidas)

---

## Requisitos

| Herramienta | Versión | Notas |
| --- | --- | --- |
| PHP | 8.2 o superior | extensiones `json`, `mbstring` y `tokenizer` (vienen por defecto) |
| Composer | 2.x | para instalar las dependencias |
| Git | 2.24 o superior | se ejecuta como proceso externo |
| Obsidian | cualquiera | la bóveda es una carpeta normal de Markdown |

## Instalación

### En una línea

**Linux / macOS**

```bash
gh repo clone CProgramacion/git-obsidian-sync && cd git-obsidian-sync && ./install.sh --link
```

**Windows (PowerShell)**

```powershell
gh repo clone CProgramacion/git-obsidian-sync; cd git-obsidian-sync; powershell -ExecutionPolicy Bypass -File .\install.ps1 -AddToPath
```

> Si no usas la CLI de GitHub: `git clone https://github.com/CProgramacion/git-obsidian-sync.git` funciona igual.

### Qué hacen los instaladores

`install.sh` y `install.ps1` son equivalentes:

1. Verifican PHP ≥ 8.2 (y sus extensiones), Git y Composer.
2. Ejecutan `composer install` (`--no-dev` / `-NoDev` para instalar solo producción).
3. Verifican los permisos de ejecución (`chmod +x` en Linux/macOS; política de ejecución en Windows) y que
   `bin/git-obsidian` arranca.
4. Opcionalmente exponen el comando en el `PATH`: `--link` crea `~/.local/bin/git-obsidian`; `-AddToPath` añade
   `bin\` al `PATH` del usuario (incluye `git-obsidian.bat`).
5. Opcionalmente instalan el hook `post-commit` en el repositorio que indiques (ver [Hook post-commit](#hook-post-commit)).

| `install.sh` | `install.ps1` | Descripción |
| --- | --- | --- |
| `--hook-repo=/ruta/repo` | `-HookRepo "C:\ruta\repo"` | instala o actualiza el hook `post-commit` |
| `--vault=/ruta/boveda` | `-Vault "C:\ruta\boveda"` | con el hook, ejecuta `init` si el repo aún no está enlazado |
| `--remove-hook` | `-RemoveHook` | quita solo el bloque de git-obsidian-sync del hook |
| `--link[=/dir]` | `-AddToPath` | deja `git-obsidian` disponible en cualquier terminal |
| `--no-dev` | `-NoDev` | instala solo dependencias de producción |
| `--no-deps` | `-NoDeps` | no ejecuta `composer install` |

## Primeros pasos

```bash
cd ~/proyectos/plataforma-ambiental

git-obsidian init --vault=~/Obsidian/MiBoveda   # 1. enlaza el repo con la bóveda
git-obsidian sync                               # 2. documenta los módulos
git-obsidian audit                              # 3. radar de deuda técnica
git-obsidian report                             # 4. bitácora de esta semana
git-obsidian inbox                              # 5. ordena tus borradores
```

Estructura resultante en la bóveda:

```text
MiBoveda/
├── Proyectos/
│   └── plataforma-ambiental/
│       ├── _Indice.md          ← mapa de módulos y radar global de deuda
│       ├── Respel.md           ← una nota viva por módulo
│       └── Usuarios.md
├── Bitacoras/
│   └── Reporte-2026-12-07.md   ← reporte semanal (lunes a viernes)
├── Borradores/                 ← deja aquí tus notas crudas…
├── Inbox/                      ← …o aquí
├── Notas-Procesadas/           ← y aparecerán limpias aquí
└── .git-obsidian/borradores-originales/   ← copia de seguridad de cada borrador procesado
```

## Comandos

Todos los comandos aceptan `--repo` (por defecto, el directorio actual) y `--vault` (por defecto, la de
`.git-obsidian.json`), además de las opciones estándar de Symfony Console (`-q`, `-v`, `--no-ansi`, `--help`).

### `init`

```bash
git-obsidian init --vault=~/Obsidian/MiBoveda [--repo=.] [--project="Plataforma Ambiental"] [--force]
```

Crea `.git-obsidian.json` en la raíz del repositorio (rutas, carpetas ignoradas y reglas de agrupación de
módulos), lo añade a `.git/info/exclude` para que nunca se versione, crea las carpetas de la bóveda y muestra los
módulos detectados en el historial.

### `sync`

```bash
git-obsidian sync [--since="1 month ago"] [--branch=develop] [--module=Respel]
```

Genera `<Bóveda>/Proyectos/<Proyecto>/<Módulo>.md` con:

- **Frontmatter YAML**: `title`, `project`, `module`, `status`, `last_sync`, `commits_count`, `tags` (y además
  `files_count`, `branch`, `last_commit`).
- **Resumen funcional** en español: qué hace el módulo y qué problema resuelve (a partir del `README.md` del
  módulo, los docblocks, los casos de uso, los endpoints, las tablas y los commits `feat`/`fix`).
- **Inventario técnico** archivo por archivo: clases, interfaces, métodos públicos con su firma, dependencias
  inyectadas, rutas, componentes, hooks, tablas y la responsabilidad de cada pieza.
- **Mapa de arquitectura vivo** (`flowchart TD`) con las conexiones reales del código.
- **Conceptos relacionados** como `[[WikiLinks]]` y una tabla de **cambios recientes**.

Ejemplo real (proyecto de demostración de los tests):

```yaml
---
title: Respel
project: proyecto-demo
module: Respel
status: activo
last_sync: '2026-12-10T23:34:55+00:00'
commits_count: 6
files_count: 11
branch: main
last_commit: '2026-12-10'
tags:
  - modulo
  - proyecto/proyecto-demo
  - typescript
  - php
  - sql
---
```

```mermaid
flowchart TD
    subgraph sg_vista["Vista / Endpoint"]
        n_RespelList("RespelList")
        n_useRegistrarResiduo("useRegistrarResiduo.ts")
        n_GET_api_respel[/"GET /api/respel"/]
        n_POST_api_respel[/"POST /api/respel"/]
        n_GET_api_respel_exportar[/"GET /api/respel/exportar"/]
    end
    subgraph sg_controlador["Controlador"]
        n_RespelController["RespelController"]
    end
    subgraph sg_caso_de_uso["Caso de Uso"]
        n_ListarResiduosUseCase("ListarResiduosUseCase")
        n_RegistrarResiduoUseCase("RegistrarResiduoUseCase")
    end
    subgraph sg_dominio["Dominio"]
        n_Residuo{{"Residuo"}}
    end
    subgraph sg_repositorio["Repositorio"]
        n_PdoResiduoRepository[["PdoResiduoRepository"]]
        n_ResiduoRepositoryInterface(["ResiduoRepositoryInterface"])
    end
    subgraph sg_base_de_datos["Base de Datos"]
        n_tabla_respel_residuos[("respel_residuos")]
    end
    n_GET_api_respel -->|"index"| n_RespelController
    n_POST_api_respel -->|"store"| n_RespelController
    n_GET_api_respel_exportar -->|"exportar"| n_RespelController
    n_RespelList -->|"GET"| n_GET_api_respel
    n_useRegistrarResiduo -->|"POST"| n_POST_api_respel
    n_ListarResiduosUseCase --> n_ResiduoRepositoryInterface
    n_RegistrarResiduoUseCase --> n_ResiduoRepositoryInterface
    n_RegistrarResiduoUseCase --> n_Residuo
    n_ResiduoRepositoryInterface --> n_Residuo
    n_RespelController --> n_RegistrarResiduoUseCase
    n_RespelController --> n_ListarResiduosUseCase
    n_PdoResiduoRepository --> n_Residuo
    n_PdoResiduoRepository -.->|"implementa"| n_ResiduoRepositoryInterface
    n_RespelController --> n_tabla_respel_residuos
    n_PdoResiduoRepository --> n_tabla_respel_residuos
```

Las flechas salen del código real: rutas de Laravel (`Route::get`, `prefix()->group()`, `apiResource`) y atributos
`#[Route]` de Symfony → controladores; inyección por constructor, `new` y llamadas estáticas → casos de uso y
repositorios; `implements` → líneas punteadas; `$table`, `DB::table()`, SQL literal y scripts `.sql` → tablas;
`fetch`/`axios` del frontend → endpoints. Fíjate en `RespelController --> respel_residuos`: el mapa también deja
a la vista las violaciones de capas.

Las etiquetas se escapan con entidades de Mermaid (`#quot;`, `#lt;`…) y los IDs usan el prefijo `n_`, así que los
diagramas son válidos aunque el código tenga nombres como `end` o textos con comillas (comprobado con el parser
real de Mermaid 11, ver [Desarrollo y calidad](#desarrollo-y-calidad)).

### `audit`

```bash
git-obsidian audit [--module=Respel] [--since="2 weeks ago"] [--all] [--fail-on=critica]
```

Audita los archivos **nuevos o modificados** (commits de los últimos 30 días + cambios sin confirmar; `--all`
para todo el repositorio) y detecta:

| Regla | Severidad |
| --- | --- |
| `DB::`, SQL literal o PDO en controladores o vistas | 🔴 Crítica |
| Complejidad ciclomática > 10 (crítica si > 20) | 🟠 Alta |
| Casos de uso sin test en `tests/` | 🟠 Alta |
| `FIXME` | 🟠 Alta |
| SQL en casos de uso, dominio que importa frameworks | 🟠 Alta |
| Métodos de más de 35 líneas (alta si > 70) | 🟡 Media |
| Clases de dominio, controladores o repositorios sin test | 🟡 Media |
| Controlador que depende de un repositorio (salta la capa de casos de uso) | 🟡 Media |
| `@deprecated`, `HACK`, `XXX` | 🟡 Media |
| `TODO`, componentes y hooks de React sin test | 🔵 Baja |

Salida en consola (ordenada por severidad):

```text
Radar de Deuda Técnica (13 hallazgos)
-------------------------------------

- [ ] CRÍTICA Violación de capas: Fachada DB:: en un controlador (línea 43): `DB::table('respel_residuos')`. (app/Modules/Respel/Http/RespelController.php:43)
- [ ] ALTA Sin test: El caso de uso `RegistrarResiduoUseCase` no tiene un test correspondiente. (app/Modules/Respel/Application/RegistrarResiduoUseCase.php:10)
- [ ] ALTA Comentario pendiente: FIXME «validar que la sede tenga licencia ambiental vigente» (app/Modules/Respel/Application/RegistrarResiduoUseCase.php:18)
- [ ] MEDIA Método largo: `RespelController::exportar()` tiene 37 líneas (máximo recomendado: 35). (app/Modules/Respel/Http/RespelController.php:41)
- [ ] BAJA Comentario pendiente: TODO «paginar el listado por sede» (app/Modules/Respel/Http/RespelController.php:26)
```

Y en la nota del módulo, dentro de `## Radar de Deuda Técnica`:

```markdown
> [!warning] 10 hallazgos · 🔴 1 crítica · 🟠 2 altas · 🟡 4 medias · 🔵 3 bajas

- [ ] 🔴 **Crítica** · Violación de capas: Fachada DB:: en un controlador (línea 43): … ^debt-9d60980d
- [ ] 🟠 **Alta** · Sin test: El caso de uso `RegistrarResiduoUseCase` no tiene un test correspondiente. … ^debt-2bf61735
```

Cada tarea lleva un ID de bloque de Obsidian (`^debt-…`) estable aunque cambien los números de línea: **si marcas
una casilla, sigue marcada en la siguiente auditoría** y el frontmatter `debt_open` descuenta las resueltas. Los
archivos que no pertenecen a ningún módulo se listan en `_Indice.md`. Con `--fail-on` el comando termina con
código 1, útil en CI.

### `report`

```bash
git-obsidian report [--from=2026-12-07] [--to=2026-12-11] [--author=ana@empresa.com]
```

Genera `<Bóveda>/Bitacoras/Reporte-AAAA-MM-DD.md` (fecha del lunes) para el periodo de **lunes a viernes de la
semana actual**. Usa todas las ramas locales y traduce los tipos de commit a lenguaje de negocio:

```markdown
### Resumen ejecutivo

Entre el lunes 7 y el viernes 11 de diciembre de 2026 se registraron **8 cambios** en **3 módulos** (Respel,
Usuarios y General). Se incorporaron **4 nuevas funcionalidades**, se resolvió **1 incidencia**, se realizaron
**2 mejoras internas** y se hizo **1 actualización de documentación**. El módulo con más actividad fue
**Respel** (6 cambios) y el día de mayor actividad fue el jueves 10 de diciembre.

### Detalle por día

#### Lunes 7 de diciembre

- **Respel**
  - Nueva funcionalidad: agrega registro de residuos peligrosos.
  - Nueva funcionalidad: expone la API de residuos.
```

Incluye además un bloque `text` **listo para copiar** en tu bitácora. Varios repositorios pueden escribir en la
misma nota semanal: cada proyecto mantiene su propia sección.

### `inbox`

```bash
git-obsidian inbox [--vault=~/Obsidian/MiBoveda] [--dry-run]
```

Procesa cada `.md` de `Borradores/` e `Inbox/`:

| Antes (`Borradores/reunion arquitectura.md`) | Después (`Notas-Procesadas/Reunión de arquitectura.md`) |
| --- | --- |
| `reunión de arquitectura:` | `# Reunión de arquitectura` + frontmatter YAML |
| `* el frontend en react…` / `+ la base…` | viñetas normalizadas a `- ` |
| `aplicar arquitectura limpia y SOLID con laravel` | `[[Clean Architecture\|arquitectura limpia]]`, `[[SOLID]]`, `[[Laravel]]` |
| `Flujo de registro:` + `1) … 2) … 3) …` | `## Flujo de registro` + diagrama `flowchart TD` |
| `Usuario -> Controlador -> Caso de uso -> Repositorio` | diagrama `flowchart LR` |
| `[ ] revisar POO` | `- [ ] revisar [[POO]]` |

Los bloques de código, enlaces y URLs nunca se modifican, solo se enlaza la primera aparición de cada concepto y
el original se archiva en `.git-obsidian/borradores-originales/<fecha>/`.

Conceptos reconocidos: Clean Architecture (arquitectura limpia), Arquitectura Hexagonal, SOLID, DDD, POO,
Inyección de Dependencias, Patrón Repositorio, Value Object, CQRS, TDD, API REST, Laravel, Eloquent, Symfony, PHP,
React, TypeScript, JavaScript, PostgreSQL, MySQL, SQL, Docker, Microservicios y Patrones de Diseño.

## Configuración (`.git-obsidian.json`)

```json
{
    "version": 1,
    "project": "plataforma-ambiental",
    "repository": "/home/ana/proyectos/plataforma-ambiental",
    "vault": "/home/ana/Obsidian/MiBoveda",
    "ignored_paths": ["vendor", "node_modules", ".git", "storage", "bootstrap/cache", "public/build", "dist", "coverage"],
    "modules": {
        "rules": [
            "app/Modules/{module}/**",
            "src/Modules/{module}/**",
            "modules/{module}/**",
            "Modules/{module}/**",
            "src/modules/{module}/**",
            "src/features/{module}/**",
            "resources/js/features/{module}/**",
            "resources/js/Pages/{module}/**",
            "packages/{module}/**"
        ],
        "ignored_scopes": ["deps", "ci", "build", "release", "docs", "..."],
        "infer_from_structure": true
    },
    "folders": {
        "projects": "Proyectos",
        "reports": "Bitacoras",
        "inbox": ["Borradores", "Inbox"],
        "processed": "Notas-Procesadas"
    },
    "audit": {
        "max_method_lines": 35,
        "max_complexity": 10,
        "test_directories": ["tests", "test", "__tests__", "spec"]
    }
}
```

- `ignored_paths`: un nombre sin `/` ignora ese segmento en cualquier nivel (`vendor`, `*.lock`); con `/` se
  compara desde la raíz (`bootstrap/cache`).
- `modules.rules`: patrones con un único `{module}`; admiten `*` y `**`.
- Las opciones `--repo` y `--vault` siempre tienen prioridad sobre el archivo.
- La variable de entorno `GIT_OBSIDIAN_TZ` (p. ej. `America/Bogota`) fija la zona horaria de los reportes si tu
  `php.ini` no define `date.timezone`.

## Cómo se agrupan los módulos

Los commits suelen estar dispersos: un mismo módulo toca controladores, modelos, vistas, rutas y SQL en carpetas
distintas. `ModuleResolver` combina cinco señales, en este orden:

1. **Reglas de ruta** (`app/Modules/{module}/**`, `src/features/{module}/**`…) y, si no hay ninguna, la
   **estructura de carpetas** (primera carpeta que no es técnica: `src/Domain/Billing/…` → `Billing`).
2. **Pistas del autor**: scope de Conventional Commits (`feat(respel): …`) o prefijo (`Respel: corrige…`).
3. **Co-cambio**: un commit sin pistas que toca archivos ya asociados a un módulo hereda ese módulo.
4. **Afinidad de nombres**: `RespelController.php`, `resources/views/respel/…` o un mensaje que menciona «respel».
5. Lo que queda se muestra como «actividad sin módulo» en `_Indice.md` (o «General» en el reporte).

`respel`, `Respel` y `RESPEL` son el mismo módulo. Los archivos que tocan muchos módulos sin un dueño claro se
marcan como transversales.

## Hook post-commit

```bash
./install.sh --hook-repo=/ruta/al/proyecto --vault=~/Obsidian/MiBoveda
```

```powershell
.\install.ps1 -HookRepo "C:\ruta\al\proyecto" -Vault "$HOME\Documents\Obsidian\MiBoveda"
```

El instalador añade a `.git/hooks/post-commit` (respetando `core.hooksPath` y cualquier contenido previo) un bloque
delimitado por `# >>> git-obsidian-sync >>>` que ejecuta `git-obsidian sync` **en segundo plano**: el commit no
espera y la salida queda en `.git/git-obsidian.log`. Reinstalar no duplica el bloque y `--remove-hook` /
`-RemoveHook` lo quita sin tocar el resto. En Windows el hook lo ejecuta Git Bash, por eso `install.ps1` lo
escribe con saltos de línea LF y sin BOM.

## Arquitectura del proyecto

Clean Architecture + DDD, con las dependencias apuntando siempre hacia el dominio:

```mermaid
flowchart LR
    P["Presentation<br/>Symfony Console"] --> A["Application<br/>casos de uso + puertos"]
    I["Infrastructure<br/>git, nikic/php-parser, symfony/yaml"] --> A
    A --> D["Domain<br/>entidades, value objects, servicios"]
    I --> D
    P --> D
```

```text
src/
├── Domain/          Sin dependencias externas (verificado por tests de arquitectura)
│   ├── Git/         CommitHash, Commit, ConventionalCommit, ChangeCategory
│   ├── Module/      ModuleName, ModulePathRule, ModuleResolver, Module
│   ├── Code/        FileAnalysis, TypeDefinition, LayerClassifier, ResponsibilityInferrer
│   ├── Diagram/     MermaidDiagram (VO siempre válido), ArchitectureMapBuilder
│   ├── Debt/        DebtSeverity, DebtItem, DebtRule (estrategia) + 5 reglas, TechnicalDebtAuditor
│   ├── Concept/     Concept, ConceptCatalog, WikiLinker, CodeConceptDetector
│   ├── Report/      WeeklyReport
│   ├── Inbox/       MarkdownCleaner, HeadingStructurer, FlowDetector, DraftNoteFormatter
│   ├── Note/        NoteDocument, AutoSection, ChecklistState
│   └── Time/        DateRange
├── Application/
│   ├── Port/        GitRepositoryInterface, VaultWriterInterface, CodeAnalyzerInterface, …
│   ├── UseCase/     SyncModuleUseCase, AuditTechnicalDebtUseCase, GenerateWeeklyReportUseCase,
│   │                FormatInboxNotesUseCase, InitializeProjectUseCase
│   ├── Dto/         peticiones y resultados de cada caso de uso
│   └── Service/     composición de Markdown, resolución de contexto, disposición de la bóveda
├── Infrastructure/
│   ├── Git/         ProcessGitRepository (symfony/process) + GitLogParser
│   ├── Analysis/    PhpAstCodeAnalyzer (nikic/php-parser), TypeScriptRegexAnalyzer, SqlRegexAnalyzer
│   ├── Vault/       ObsidianMarkdownVaultWriter, FilesystemVaultReader, FrontmatterCodec, AutoSectionMerger
│   └── Config/      JsonConfigRepository
└── Presentation/
    └── Cli/         ApplicationFactory (raíz de composición) y los 5 comandos
```

Las decisiones de diseño y sus motivos están en [`DECISIONS.md`](DECISIONS.md).

## Desarrollo y calidad

```bash
composer install
composer qa            # PHPCS (PSR-12) + PHPStan (nivel 8) + Pest
./vendor/bin/pest      # 383 tests: unitarios, integración, arquitectura y extremo a extremo
./vendor/bin/phpstan analyse
./vendor/bin/phpcs
```

- **Tests unitarios** de todos los value objects, servicios de dominio y casos de uso (con dobles en memoria).
- **Tests de arquitectura** (Pest): `App\Domain` no usa `App\Infrastructure`, `App\Presentation`,
  `App\Application`, `Symfony` ni `PhpParser`; la aplicación no depende de infraestructura; los VOs son `final
  readonly`; los puertos son interfaces; presets `php` y `security`.
- **Tests de integración** con repositorios Git reales.
- **Tests de extremo a extremo**: `GitFixtureBuilder` crea repositorios temporales en `/tmp` con commits reales
  de PHP, TypeScript y SQL, ejecuta el binario `bin/git-obsidian` con los 5 comandos y verifica el YAML, la
  validez de los diagramas Mermaid, la idempotencia, los checklists y el hook `post-commit` de ambos
  instaladores (el de PowerShell se ejecuta si `pwsh` está disponible o se define `GIT_OBSIDIAN_PWSH`).

Validación opcional con el parser real de Mermaid:

```bash
cd tools/mermaid && npm install && npx playwright install chromium
node validate.js ~/Obsidian/MiBoveda
```

## Limitaciones conocidas

- El análisis de TypeScript/JavaScript y SQL usa expresiones regulares sobre el código con comentarios y cadenas
  enmascarados: es fiable con código formateado de forma convencional, pero no es un parser completo.
- El resumen funcional se redacta con heurísticas (README del módulo, docblocks, nombres y commits), sin IA.
- Los instaladores se probaron en Linux con Bash y con PowerShell 7; en Windows el hook depende de Git Bash, que
  se instala con Git for Windows.
