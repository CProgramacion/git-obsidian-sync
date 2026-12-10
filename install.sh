#!/usr/bin/env bash
#
# Instalador de git-obsidian-sync para Linux y macOS.
#
#   ./install.sh                                     # dependencias + permisos
#   ./install.sh --hook-repo=/ruta/proyecto          # además, hook post-commit en ese repositorio
#   ./install.sh --hook-repo=/ruta/proyecto --vault=~/Obsidian/MiBoveda --link
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BIN="$SCRIPT_DIR/bin/git-obsidian"
HOOK_START="# >>> git-obsidian-sync >>>"
HOOK_END="# <<< git-obsidian-sync <<<"

HOOK_REPO=""
VAULT=""
LINK_DIR=""
NO_DEPS=0
NO_DEV=0
REMOVE_HOOK=0

usage() {
    cat <<'USAGE'
Uso: ./install.sh [opciones]

  --hook-repo=/ruta/repo   Instala (o actualiza) el hook post-commit que ejecuta
                           "git-obsidian sync" en segundo plano tras cada commit.
  --vault=/ruta/boveda     Con --hook-repo: ejecuta "git-obsidian init" si el
                           repositorio todavía no tiene .git-obsidian.json.
  --remove-hook            Con --hook-repo: elimina el hook de git-obsidian-sync.
  --link[=/directorio]     Crea un enlace "git-obsidian" en el directorio indicado
                           (por defecto ~/.local/bin) para usarlo desde cualquier sitio.
  --no-dev                 Instala solo las dependencias de producción.
  --no-deps                No ejecuta composer install.
  -h, --help               Muestra esta ayuda.
USAGE
}

info() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
ok() { printf '\033[1;32m✔\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m!\033[0m %s\n' "$*"; }
fail() {
    printf '\033[1;31m✖ %s\033[0m\n' "$*" >&2
    exit 1
}

expand_path() {
    case "$1" in
        "~") printf '%s' "$HOME" ;;
        "~/"*) printf '%s/%s' "$HOME" "${1#~/}" ;;
        *) printf '%s' "$1" ;;
    esac
}

for argument in "$@"; do
    case "$argument" in
        --hook-repo=*) HOOK_REPO="$(expand_path "${argument#*=}")" ;;
        --vault=*) VAULT="$(expand_path "${argument#*=}")" ;;
        --link) LINK_DIR="$HOME/.local/bin" ;;
        --link=*) LINK_DIR="$(expand_path "${argument#*=}")" ;;
        --no-deps) NO_DEPS=1 ;;
        --no-dev) NO_DEV=1 ;;
        --remove-hook) REMOVE_HOOK=1 ;;
        -h | --help)
            usage
            exit 0
            ;;
        *)
            usage >&2
            fail "Opción desconocida: $argument"
            ;;
    esac
done

# Quita el bloque de git-obsidian-sync de un hook conservando el resto de su contenido.
strip_block() {
    awk -v start="$HOOK_START" -v end="$HOOK_END" '
        $0 == start { skipping = 1; next }
        $0 == end { skipping = 0; next }
        !skipping { print }
    ' "$1"
}

hooks_directory() {
    local root="$1" hooks
    hooks="$(git -C "$root" rev-parse --git-path hooks)"
    case "$hooks" in
        /*) printf '%s' "$hooks" ;;
        *) printf '%s/%s' "$root" "$hooks" ;;
    esac
}

install_hook() {
    local root="$1" hooks hook existing escaped_bin
    hooks="$(hooks_directory "$root")"
    hook="$hooks/post-commit"
    mkdir -p "$hooks"

    existing=""
    if [ -f "$hook" ]; then
        existing="$(strip_block "$hook")"
    fi
    if [ -z "$(printf '%s' "$existing" | tr -d '[:space:]')" ]; then
        existing="#!/bin/sh"
    fi

    escaped_bin="$(printf '%s' "$BIN" | sed "s/'/'\\\\''/g")"

    {
        printf '%s\n\n' "$existing"
        printf '%s\n' "$HOOK_START"
        printf '%s\n' "# Sincroniza la documentación de Obsidian en segundo plano tras cada commit."
        printf '%s\n' "# Generado por install.sh de git-obsidian-sync; se puede reinstalar sin duplicarse."
        printf "GIT_OBSIDIAN_BIN='%s'\n" "$escaped_bin"
        cat <<'BLOCK'
if [ -f "$GIT_OBSIDIAN_BIN" ] && command -v php >/dev/null 2>&1; then
    GIT_OBSIDIAN_REPO="$(git rev-parse --show-toplevel)"
    GIT_OBSIDIAN_LOG="$(git rev-parse --git-path git-obsidian.log)"
    ( nohup php "$GIT_OBSIDIAN_BIN" sync --repo="$GIT_OBSIDIAN_REPO" --no-interaction --no-ansi \
        </dev/null >>"$GIT_OBSIDIAN_LOG" 2>&1 & ) >/dev/null 2>&1
fi
BLOCK
        printf '%s\n' "$HOOK_END"
    } >"$hook.tmp"

    mv "$hook.tmp" "$hook"
    chmod +x "$hook"
    ok "Hook post-commit instalado en $hook"
}

remove_hook() {
    local root="$1" hook rest
    hook="$(hooks_directory "$root")/post-commit"

    if [ ! -f "$hook" ]; then
        warn "No hay hook post-commit en $root"
        return
    fi

    rest="$(strip_block "$hook")"
    if [ -z "$(printf '%s' "$rest" | grep -v '^#!' | tr -d '[:space:]')" ]; then
        rm -f "$hook"
    else
        printf '%s\n' "$rest" >"$hook"
    fi

    ok "Hook de git-obsidian-sync eliminado de $root"
}

info "Comprobando requisitos…"
command -v php >/dev/null 2>&1 || fail "PHP no está instalado (se requiere PHP 8.2 o superior)."
php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || fail "Se requiere PHP 8.2 o superior (versión actual: $(php -r 'echo PHP_VERSION;'))."
for extension in json mbstring tokenizer; do
    php -m | grep -qix "$extension" || fail "Falta la extensión de PHP '$extension'."
done
command -v git >/dev/null 2>&1 || fail "git no está instalado."
ok "PHP $(php -r 'echo PHP_VERSION;') y $(git --version)"

if [ "$NO_DEPS" -eq 0 ]; then
    command -v composer >/dev/null 2>&1 || fail "Composer no está instalado: https://getcomposer.org/download/"
    info "Instalando dependencias con Composer…"
    composer_flags=(install --no-interaction --no-progress --prefer-dist --optimize-autoloader)
    if [ "$NO_DEV" -eq 1 ]; then
        composer_flags+=(--no-dev)
    fi
    (cd "$SCRIPT_DIR" && composer "${composer_flags[@]}")
fi
[ -f "$SCRIPT_DIR/vendor/autoload.php" ] || fail "Falta vendor/autoload.php: ejecuta composer install en $SCRIPT_DIR."

info "Verificando permisos de ejecución…"
chmod +x "$BIN" "$SCRIPT_DIR/install.sh"
[ -x "$BIN" ] || fail "No se pudo dar permiso de ejecución a $BIN."
"$BIN" --version >/dev/null || fail "bin/git-obsidian no arranca; revisa la salida anterior."
ok "$("$BIN" --version --no-ansi)"

if [ -n "$LINK_DIR" ]; then
    mkdir -p "$LINK_DIR"
    ln -sf "$BIN" "$LINK_DIR/git-obsidian"
    ok "Enlace creado: $LINK_DIR/git-obsidian"
    case ":$PATH:" in
        *":$LINK_DIR:"*) ;;
        *) warn "Añade $LINK_DIR a tu PATH (p. ej. en ~/.bashrc o ~/.zshrc)." ;;
    esac
fi

if [ -n "$HOOK_REPO" ]; then
    git -C "$HOOK_REPO" rev-parse --is-inside-work-tree >/dev/null 2>&1 || fail "$HOOK_REPO no es un repositorio Git."
    REPO_ROOT="$(git -C "$HOOK_REPO" rev-parse --show-toplevel)"

    if [ "$REMOVE_HOOK" -eq 1 ]; then
        remove_hook "$REPO_ROOT"
        exit 0
    fi

    install_hook "$REPO_ROOT"

    if [ ! -f "$REPO_ROOT/.git-obsidian.json" ]; then
        if [ -n "$VAULT" ]; then
            "$BIN" init --repo="$REPO_ROOT" --vault="$VAULT" --no-interaction
        else
            warn "El repositorio aún no está enlazado a una bóveda. Ejecuta:"
            warn "  $BIN init --repo=\"$REPO_ROOT\" --vault=/ruta/a/tu/boveda"
        fi
    fi
fi

ok "git-obsidian-sync listo. Prueba: $BIN --help"
