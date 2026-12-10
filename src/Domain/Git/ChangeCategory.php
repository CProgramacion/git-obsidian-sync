<?php

declare(strict_types=1);

namespace App\Domain\Git;

use App\Domain\Shared\Text;

/**
 * Categoría de negocio de un cambio, derivada de Conventional Commits o inferida del mensaje.
 */
enum ChangeCategory: string
{
    case Feature = 'feat';
    case Fix = 'fix';
    case Refactor = 'refactor';
    case Performance = 'perf';
    case Docs = 'docs';
    case Test = 'test';
    case Style = 'style';
    case Build = 'build';
    case Chore = 'chore';
    case Revert = 'revert';
    case Other = 'otro';

    public static function fromType(?string $type): self
    {
        if ($type === null) {
            return self::Other;
        }

        return match (strtolower($type)) {
            'feat', 'feature' => self::Feature,
            'fix', 'bugfix', 'hotfix' => self::Fix,
            'refactor' => self::Refactor,
            'perf' => self::Performance,
            'docs', 'doc' => self::Docs,
            'test', 'tests' => self::Test,
            'style' => self::Style,
            'build', 'ci' => self::Build,
            'chore' => self::Chore,
            'revert' => self::Revert,
            default => self::Other,
        };
    }

    /**
     * Infiere la categoría de mensajes que no siguen Conventional Commits.
     */
    public static function infer(string $description): self
    {
        $text = mb_strtolower(Text::stripAccents($description));

        $rules = [
            '/^revert\b/' => self::Revert,
            '/\b(corrige|corregir|correccion|arregla|arreglo|soluciona|solucion|fix|fixes|fixed|bug|hotfix)\b/'
                => self::Fix,
            '/\b(agrega|agregar|anade|anadir|implementa|implementar|crea|crear|nuevo|nueva|add|adds|added|'
                . 'implement|implements|create|creates|introduce|introduces|feature)\b/' => self::Feature,
            '/\b(refactor\w*|reorganiza\w*|limpia\w*|simplifica\w*|extrae|renombra\w*|rename\w*|cleanup|ajusta\w*|'
                . 'ajuste\w*|mejora\w*)\b/'
                => self::Refactor,
            '/\b(rendimiento|optimiza\w*|performance|perf)\b/' => self::Performance,
            '/\b(docs?|documenta\w*|readme)\b/' => self::Docs,
            '/\b(tests?|pruebas?|spec)\b/' => self::Test,
            '/\b(deps?|dependencias?|bump|upgrade|configura\w*|config|actualiza\w*|update\w*)\b/' => self::Chore,
        ];

        foreach ($rules as $pattern => $category) {
            if (preg_match($pattern, $text) === 1) {
                return $category;
            }
        }

        return self::Other;
    }

    /**
     * Etiqueta en lenguaje no técnico (singular).
     */
    public function label(): string
    {
        return match ($this) {
            self::Feature => 'Nueva funcionalidad',
            self::Fix => 'Corrección',
            self::Refactor => 'Mejora interna',
            self::Performance => 'Mejora de rendimiento',
            self::Docs => 'Documentación',
            self::Test => 'Pruebas de calidad',
            self::Style => 'Ajuste de formato',
            self::Build => 'Infraestructura y despliegue',
            self::Chore => 'Mantenimiento',
            self::Revert => 'Reversión de cambios',
            self::Other => 'Otro cambio',
        };
    }

    /**
     * Grupo para el resumen ejecutivo.
     */
    public function group(): string
    {
        return match ($this) {
            self::Feature => 'funcionalidades',
            self::Fix => 'correcciones',
            self::Docs => 'documentacion',
            self::Refactor, self::Performance, self::Test, self::Style, self::Build, self::Chore => 'mejoras',
            self::Revert, self::Other => 'otros',
        };
    }

    /**
     * Prioridad de visualización (menor = más relevante para negocio).
     */
    public function priority(): int
    {
        return match ($this) {
            self::Feature => 1,
            self::Fix => 2,
            self::Performance => 3,
            self::Refactor => 4,
            self::Docs => 5,
            self::Test => 6,
            self::Build => 7,
            self::Chore => 8,
            self::Style => 9,
            self::Revert => 10,
            self::Other => 11,
        };
    }
}
