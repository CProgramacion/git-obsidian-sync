<?php

declare(strict_types=1);

namespace App\Domain\Concept;

use App\Domain\Shared\InvalidValueException;

/**
 * Catálogo de conceptos técnicos reconocidos. El orden importa: los conceptos más específicos
 * van antes para que "PostgreSQL" no se confunda con "SQL".
 */
final class ConceptCatalog
{
    public const CLEAN_ARCHITECTURE = 'Clean Architecture';
    public const HEXAGONAL = 'Arquitectura Hexagonal';
    public const SOLID = 'SOLID';
    public const DDD = 'Domain-Driven Design';
    public const POO = 'POO';
    public const DEPENDENCY_INJECTION = 'Inyección de Dependencias';
    public const REPOSITORY_PATTERN = 'Patrón Repositorio';
    public const VALUE_OBJECT = 'Value Object';
    public const CQRS = 'CQRS';
    public const TDD = 'TDD';
    public const API_REST = 'API REST';
    public const LARAVEL = 'Laravel';
    public const ELOQUENT = 'Eloquent';
    public const SYMFONY = 'Symfony';
    public const PHP = 'PHP';
    public const REACT = 'React';
    public const TYPESCRIPT = 'TypeScript';
    public const JAVASCRIPT = 'JavaScript';
    public const POSTGRESQL = 'PostgreSQL';
    public const MYSQL = 'MySQL';
    public const SQL = 'SQL';
    public const DOCKER = 'Docker';
    public const MICROSERVICES = 'Microservicios';
    public const DESIGN_PATTERNS = 'Patrones de Diseño';

    /** @var list<Concept>|null */
    private static ?array $defaults = null;

    private function __construct()
    {
    }

    /**
     * @return list<Concept>
     */
    public static function all(): array
    {
        return self::$defaults ??= [
            new Concept(self::CLEAN_ARCHITECTURE, 'clean-architecture', [
                'clean\s+architecture',
                'arquitectura\s+limpia',
            ]),
            new Concept(self::HEXAGONAL, 'arquitectura-hexagonal', [
                'arquitectura\s+hexagonal',
                'hexagonal\s+architecture',
                'puertos\s+y\s+adaptadores',
                'ports\s+(?:and|&)\s+adapters',
            ]),
            new Concept(self::SOLID, 'solid', ['(?-i:SOLID)']),
            new Concept(self::DDD, 'ddd', [
                '(?-i:DDD)',
                'domain[\s-]+driven\s+design',
                'dise[ñn]o\s+guiado\s+por\s+(?:el\s+)?dominio',
            ]),
            new Concept(self::POO, 'poo', [
                '(?-i:POO)',
                '(?-i:OOP)',
                'programaci[oó]n\s+orientada\s+a\s+objetos',
                'orientaci[oó]n\s+a\s+objetos',
                'object[\s-]+oriented\s+programming',
            ]),
            new Concept(self::DEPENDENCY_INJECTION, 'inyeccion-de-dependencias', [
                'inyecci[oó]n\s+de\s+dependencias',
                'dependency\s+injection',
            ]),
            new Concept(self::REPOSITORY_PATTERN, 'patron-repositorio', [
                'patr[oó]n\s+repositor(?:io|y)',
                'repository\s+pattern',
            ]),
            new Concept(self::VALUE_OBJECT, 'value-object', [
                'value\s+objects?',
                'objetos?\s+de\s+valor',
            ]),
            new Concept(self::CQRS, 'cqrs', ['(?-i:CQRS)']),
            new Concept(self::TDD, 'tdd', [
                '(?-i:TDD)',
                'test[\s-]+driven\s+development',
                'desarrollo\s+guiado\s+por\s+(?:pruebas|tests)',
            ]),
            new Concept(self::API_REST, 'api-rest', [
                'api\s+rest(?:ful)?',
                'rest(?:ful)?\s+api',
            ]),
            new Concept(self::LARAVEL, 'laravel', ['laravel']),
            new Concept(self::ELOQUENT, 'eloquent', ['eloquent']),
            new Concept(self::SYMFONY, 'symfony', ['symfony']),
            new Concept(self::PHP, 'php', ['(?-i:PHP)']),
            new Concept(self::REACT, 'react', ['react(?:\.?js)?']),
            new Concept(self::TYPESCRIPT, 'typescript', ['typescript']),
            new Concept(self::JAVASCRIPT, 'javascript', ['javascript']),
            new Concept(self::POSTGRESQL, 'postgresql', ['postgre(?:s|sql)']),
            new Concept(self::MYSQL, 'mysql', ['mysql', 'mariadb']),
            new Concept(self::SQL, 'sql', ['(?-i:SQL)']),
            new Concept(self::DOCKER, 'docker', ['docker']),
            new Concept(self::MICROSERVICES, 'microservicios', ['microservicios?', 'microservices?']),
            new Concept(self::DESIGN_PATTERNS, 'patrones-de-diseno', [
                'patrones\s+de\s+dise[ñn]o',
                'design\s+patterns?',
            ]),
        ];
    }

    public static function get(string $name): Concept
    {
        foreach (self::all() as $concept) {
            if ($concept->name === $name) {
                return $concept;
            }
        }

        throw InvalidValueException::because(sprintf('El concepto "%s" no existe en el catálogo.', $name));
    }
}
