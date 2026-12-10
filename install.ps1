<#
.SYNOPSIS
    Instalador de git-obsidian-sync para Windows (Windows PowerShell 5.1 o PowerShell 7+).

.DESCRIPTION
    Verifica PHP 8.2+, Git y Composer, instala las dependencias, comprueba los permisos de
    ejecución y, opcionalmente, instala un hook post-commit en un repositorio para que
    "git-obsidian sync" se ejecute en segundo plano tras cada commit.

.PARAMETER HookRepo
    Ruta del repositorio en el que instalar (o actualizar) el hook post-commit.

.PARAMETER Vault
    Ruta de la bóveda de Obsidian. Con -HookRepo, ejecuta "git-obsidian init" si el
    repositorio todavía no tiene .git-obsidian.json.

.PARAMETER RemoveHook
    Con -HookRepo, elimina el bloque de git-obsidian-sync del hook y conserva el resto.

.PARAMETER AddToPath
    Añade la carpeta bin al PATH del usuario para usar "git-obsidian" desde cualquier terminal.

.PARAMETER NoDeps
    No ejecuta composer install.

.PARAMETER NoDev
    Instala solo las dependencias de producción.

.EXAMPLE
    .\install.ps1

.EXAMPLE
    .\install.ps1 -HookRepo "C:\ruta\proyecto" -Vault "$HOME\Documents\Obsidian\MiBoveda" -AddToPath

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\install.ps1 -HookRepo "C:\ruta\proyecto"
#>
[CmdletBinding()]
param(
    [string]$HookRepo,
    [string]$Vault,
    [switch]$RemoveHook,
    [switch]$AddToPath,
    [switch]$NoDeps,
    [switch]$NoDev
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$HookStart = '# >>> git-obsidian-sync >>>'
$HookEnd = '# <<< git-obsidian-sync <<<'
$Root = $PSScriptRoot
$Bin = Join-Path (Join-Path $Root 'bin') 'git-obsidian'
$IsWindowsHost = ($env:OS -eq 'Windows_NT')

function Write-Step([string]$Message) { Write-Host "==> $Message" -ForegroundColor Cyan }
function Write-Ok([string]$Message) { Write-Host "[OK] $Message" -ForegroundColor Green }
function Write-Warn([string]$Message) { Write-Host "[!] $Message" -ForegroundColor Yellow }

function Stop-Install([string]$Message) {
    Write-Host "[ERROR] $Message" -ForegroundColor Red
    exit 1
}

function Test-Command([string]$Name) {
    return [bool](Get-Command $Name -ErrorAction SilentlyContinue)
}

function Expand-UserPath([string]$Path) {
    if ($Path -and $Path.StartsWith('~')) {
        return $HOME + $Path.Substring(1)
    }

    return $Path
}

function Write-Utf8NoBom([string]$Path, [string]$Content) {
    $normalized = $Content -replace "`r`n", "`n"
    [System.IO.File]::WriteAllText($Path, $normalized, (New-Object System.Text.UTF8Encoding($false)))
}

function Remove-HookBlock([string]$Content) {
    $pattern = '(?ms)^' + [regex]::Escape($HookStart) + '.*?^' + [regex]::Escape($HookEnd) + '[ \t]*(\r?\n)?'

    return [regex]::Replace($Content, $pattern, '')
}

function Get-HooksDirectory([string]$RepoRoot) {
    $hooks = (& git -C $RepoRoot rev-parse --git-path hooks)
    if ($LASTEXITCODE -ne 0 -or -not $hooks) {
        Stop-Install "No se pudo localizar la carpeta de hooks de $RepoRoot."
    }

    $hooks = $hooks.Trim()
    if (-not [System.IO.Path]::IsPathRooted($hooks)) {
        $hooks = Join-Path $RepoRoot $hooks
    }

    return $hooks
}

Write-Step 'Verificando permisos de ejecución de scripts...'
if ($IsWindowsHost) {
    $policy = Get-ExecutionPolicy
    if ($policy -in @('Restricted', 'AllSigned')) {
        Write-Warn "La política de ejecución actual es '$policy'. Si PowerShell bloquea el script, ejecuta:"
        Write-Warn '  Set-ExecutionPolicy -Scope CurrentUser -ExecutionPolicy RemoteSigned'
    }
    else {
        Write-Ok "Política de ejecución: $policy"
    }
}
else {
    Write-Ok 'Sistema no Windows: no aplica la política de ejecución.'
}

Write-Step 'Comprobando requisitos...'
if (-not (Test-Command 'php')) {
    Stop-Install 'PHP no está en el PATH (se requiere PHP 8.2 o superior): https://windows.php.net/download/'
}

& php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'
if ($LASTEXITCODE -ne 0) {
    Stop-Install ('Se requiere PHP 8.2 o superior (versión actual: {0}).' -f (& php -r 'echo PHP_VERSION;'))
}

$modules = @(& php -m | ForEach-Object { $_.Trim().ToLowerInvariant() })
foreach ($extension in @('json', 'mbstring', 'tokenizer')) {
    if ($modules -notcontains $extension) {
        Stop-Install "Falta la extensión de PHP '$extension' (actívala en php.ini)."
    }
}

if (-not (Test-Command 'git')) {
    Stop-Install 'Git no está en el PATH: https://git-scm.com/download/win'
}

Write-Ok ('PHP {0} y {1}' -f (& php -r 'echo PHP_VERSION;'), (& git --version))

if (-not $NoDeps) {
    if (-not (Test-Command 'composer')) {
        Stop-Install 'Composer no está instalado: https://getcomposer.org/Composer-Setup.exe'
    }

    Write-Step 'Instalando dependencias con Composer...'
    $composerArguments = @('install', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader')
    if ($NoDev) {
        $composerArguments += '--no-dev'
    }

    Push-Location $Root
    try {
        & composer @composerArguments
        if ($LASTEXITCODE -ne 0) {
            Stop-Install 'composer install falló; revisa la salida anterior.'
        }
    }
    finally {
        Pop-Location
    }
}

if (-not (Test-Path (Join-Path (Join-Path $Root 'vendor') 'autoload.php'))) {
    Stop-Install "Falta vendor/autoload.php: ejecuta composer install en $Root."
}

Write-Step 'Verificando el ejecutable...'
if (-not (Test-Path $Bin)) {
    Stop-Install "No se encuentra $Bin."
}

if (-not $IsWindowsHost -and (Test-Command 'chmod')) {
    & chmod +x $Bin
}

$version = & php $Bin --version --no-ansi
if ($LASTEXITCODE -ne 0) {
    Stop-Install 'bin/git-obsidian no arranca; revisa la salida anterior.'
}
Write-Ok "$version"

if ($AddToPath) {
    $binDirectory = Join-Path $Root 'bin'
    if ($IsWindowsHost) {
        $userPath = [Environment]::GetEnvironmentVariable('Path', 'User')
        if (-not $userPath) {
            $userPath = ''
        }

        $entries = @($userPath -split ';' | Where-Object { $_ -ne '' })
        if ($entries -notcontains $binDirectory) {
            [Environment]::SetEnvironmentVariable('Path', (($entries + $binDirectory) -join ';'), 'User')
            Write-Ok "Añadido al PATH del usuario: $binDirectory (abre una terminal nueva)."
        }
        else {
            Write-Ok "El PATH del usuario ya contiene $binDirectory."
        }
    }
    else {
        Write-Warn 'En Linux/macOS usa ./install.sh --link para crear el enlace en ~/.local/bin.'
    }
}

if ($HookRepo) {
    $HookRepo = Expand-UserPath $HookRepo
    $repoRoot = (& git -C $HookRepo rev-parse --show-toplevel 2>$null)
    if ($LASTEXITCODE -ne 0 -or -not $repoRoot) {
        Stop-Install "$HookRepo no es un repositorio Git."
    }

    $repoRoot = $repoRoot.Trim()
    $hooksDirectory = Get-HooksDirectory $repoRoot
    $hook = Join-Path $hooksDirectory 'post-commit'

    $existing = ''
    if (Test-Path $hook) {
        $existing = Remove-HookBlock ([System.IO.File]::ReadAllText($hook))
    }

    if ($RemoveHook) {
        $rest = (@($existing -split "`n" | Where-Object { $_ -notmatch '^#!' }) -join "`n").Trim()
        if ($rest -eq '') {
            if (Test-Path $hook) {
                Remove-Item $hook -Force
            }
        }
        else {
            Write-Utf8NoBom $hook ($existing.TrimEnd() + "`n")
        }

        Write-Ok "Hook de git-obsidian-sync eliminado de $repoRoot"
        exit 0
    }

    if ($existing.Trim() -eq '') {
        $existing = '#!/bin/sh'
    }

    $binForShell = ($Bin -replace '\\', '/') -replace "'", "'\''"
    $block = @(
        $HookStart,
        '# Sincroniza la documentación de Obsidian en segundo plano tras cada commit.',
        '# Generado por install.ps1 de git-obsidian-sync; se puede reinstalar sin duplicarse.',
        "GIT_OBSIDIAN_BIN='$binForShell'",
        'if [ -f "$GIT_OBSIDIAN_BIN" ] && command -v php >/dev/null 2>&1; then',
        '    GIT_OBSIDIAN_REPO="$(git rev-parse --show-toplevel)"',
        '    GIT_OBSIDIAN_LOG="$(git rev-parse --git-path git-obsidian.log)"',
        '    ( php "$GIT_OBSIDIAN_BIN" sync --repo="$GIT_OBSIDIAN_REPO" --no-interaction --no-ansi \',
        '        </dev/null >>"$GIT_OBSIDIAN_LOG" 2>&1 & ) >/dev/null 2>&1',
        'fi',
        $HookEnd
    ) -join "`n"

    New-Item -ItemType Directory -Force -Path $hooksDirectory | Out-Null
    Write-Utf8NoBom $hook ($existing.TrimEnd() + "`n`n" + $block + "`n")
    if (-not $IsWindowsHost -and (Test-Command 'chmod')) {
        & chmod +x $hook
    }
    Write-Ok "Hook post-commit instalado en $hook"

    if (-not (Test-Path (Join-Path $repoRoot '.git-obsidian.json'))) {
        if ($Vault) {
            & php $Bin init "--repo=$repoRoot" ("--vault=" + (Expand-UserPath $Vault)) --no-interaction
            if ($LASTEXITCODE -ne 0) {
                Stop-Install 'git-obsidian init falló; revisa la salida anterior.'
            }
        }
        else {
            Write-Warn 'El repositorio aún no está enlazado a una bóveda. Ejecuta:'
            Write-Warn "  php `"$Bin`" init --repo=`"$repoRoot`" --vault=C:\ruta\a\tu\boveda"
        }
    }
}

Write-Ok "git-obsidian-sync listo. Prueba: php `"$Bin`" --help"
