<?php

declare(strict_types=1);

namespace App\Domain\Code;

use App\Domain\Shared\Text;

/**
 * Describe en español la responsabilidad de clases, funciones y archivos a partir de su
 * docblock o, si no lo hay, de las convenciones de nombres de cada capa.
 */
final readonly class ResponsibilityInferrer
{
    /**
     * Sufijo => plantilla. %s es el sujeto en minúsculas; %Q es el sujeto entre comillas latinas.
     */
    private const CLASS_SUFFIXES = [
        'Controller' => 'Atiende las peticiones HTTP de %s y delega la lógica en la capa de aplicación.',
        'UseCase' => 'Caso de uso %Q: orquesta la lógica de negocio de esta operación.',
        'Interactor' => 'Caso de uso %Q: orquesta la lógica de negocio de esta operación.',
        'CommandHandler' => 'Manejador del comando %Q.',
        'QueryHandler' => 'Manejador de la consulta %Q.',
        'Handler' => 'Manejador de %Q.',
        'Action' => 'Acción de aplicación %Q.',
        'Service' => 'Servicio que encapsula la lógica de %s.',
        'Repository' => 'Implementa el acceso a datos de %s.',
        'Request' => 'Valida los datos de entrada de %s.',
        'Resource' => 'Transforma %s al formato de respuesta de la API.',
        'Middleware' => 'Filtra las peticiones HTTP: %s.',
        'Policy' => 'Define los permisos de acceso sobre %s.',
        'Event' => 'Evento que comunica %s.',
        'Listener' => 'Reacciona a los eventos de %s.',
        'Subscriber' => 'Reacciona a los eventos de %s.',
        'Job' => 'Tarea en segundo plano: %s.',
        'Notification' => 'Envía notificaciones de %s.',
        'Mail' => 'Envía correos de %s.',
        'Exception' => 'Error específico: %s.',
        'Factory' => 'Fabrica instancias de %s.',
        'Seeder' => 'Carga datos iniciales de %s.',
        'ServiceProvider' => 'Registra los servicios de %s en el contenedor de dependencias.',
        'Provider' => 'Registra los servicios de %s en el contenedor de dependencias.',
        'Query' => 'Mensaje de consulta %Q.',
        'Dto' => 'Objeto de transferencia de datos de %s.',
        'DTO' => 'Objeto de transferencia de datos de %s.',
        'Data' => 'Objeto de transferencia de datos de %s.',
        'Mapper' => 'Convierte %s entre representaciones.',
        'Validator' => 'Valida las reglas de %s.',
        'Presenter' => 'Prepara %s para su presentación.',
        'ViewModel' => 'Prepara %s para su presentación.',
        'Client' => 'Cliente de integración con %s.',
        'Gateway' => 'Puerta de enlace hacia %s.',
        'Entity' => 'Entidad de dominio que modela %s.',
        'ValueObject' => 'Objeto de valor inmutable que modela %s.',
        'Test' => 'Pruebas automatizadas de %s.',
    ];

    private const TECHNOLOGIES = [
        'Eloquent' => 'Eloquent',
        'Doctrine' => 'Doctrine',
        'InMemory' => 'memoria',
        'Pdo' => 'PDO',
        'MySql' => 'MySQL',
        'Mysql' => 'MySQL',
        'Postgres' => 'PostgreSQL',
        'Pgsql' => 'PostgreSQL',
        'Sqlite' => 'SQLite',
        'Redis' => 'Redis',
        'Http' => 'HTTP',
        'Rest' => 'REST',
        'Csv' => 'CSV',
        'Json' => 'JSON',
    ];

    public function __construct(private LayerClassifier $classifier = new LayerClassifier())
    {
    }

    public function forType(TypeDefinition $type, string $path): string
    {
        if ($type->summary !== null && trim($type->summary) !== '') {
            return $this->sentence($type->summary);
        }

        $name = $type->name;

        if ($type->kind === TypeKind::InterfaceType) {
            $subject = $this->subject($name, ['RepositoryInterface', 'Interface', 'Contract']);
            if (str_ends_with($name, 'Repository') || str_ends_with($name, 'RepositoryInterface')) {
                return sprintf(
                    'Contrato de persistencia para %s.',
                    $this->subject($name, ['RepositoryInterface', 'Repository']),
                );
            }

            return sprintf('Contrato (interfaz) que define %s.', $subject);
        }

        if ($type->kind === TypeKind::TraitType) {
            return sprintf('Comportamiento reutilizable: %s.', $this->subject($name, ['Trait']));
        }

        if ($type->kind === TypeKind::EnumType) {
            return sprintf('Enumeración de los valores posibles de %s.', $this->subject($name, ['Enum']));
        }

        if ($type->kind === TypeKind::TypeAlias) {
            return sprintf('Tipo que describe la forma de %s.', $this->subject($name, ['Type', 'Props']));
        }

        if ($this->classifier->isEloquentModel($type)) {
            return sprintf(
                'Modelo Eloquent que representa la tabla «%s».',
                $type->tableName ?? self::conventionalTable($name),
            );
        }

        if (str_ends_with($name, 'Command')) {
            $layer = $this->classifier->classifyType($type, $path);

            return $layer === Layer::Controller
                ? sprintf('Comando de consola: %s.', $this->subject($name, ['Command']))
                : sprintf('Mensaje de comando %s.', $this->quoted($this->subject($name, ['Command'])));
        }

        foreach (self::CLASS_SUFFIXES as $suffix => $template) {
            if ($name !== $suffix && str_ends_with($name, $suffix)) {
                [$technology, $base] = $this->technologyPrefix(substr($name, 0, -strlen($suffix)));
                $sentence = $this->fill($template, $this->subject($base, []));

                return $technology === null ? $sentence : rtrim($sentence, '.') . sprintf(' (con %s).', $technology);
            }
        }

        return $this->byLayer($type, $path);
    }

    public function forFunction(FunctionInfo $function, FileAnalysis $file): string
    {
        if ($function->summary !== null && trim($function->summary) !== '') {
            return $this->sentence($function->summary);
        }

        if ($function->hook) {
            return sprintf('Hook de React que encapsula %s.', $this->subject(substr($function->name, 3), []));
        }

        if ($function->component) {
            $calls = array_map(static fn (ApiCall $call): string => $call->label(), $file->apiCalls);
            $calls = array_values(array_unique($calls));

            return $calls === []
                ? sprintf('Componente de interfaz %s.', $this->quoted($function->name))
                : sprintf(
                    'Componente de interfaz %s que consume %s.',
                    $this->quoted($function->name),
                    Text::joinList(array_map(static fn (string $c): string => '`' . $c . '`', $calls)),
                );
        }

        return sprintf('Función que implementa %s.', $this->subject($function->name, []));
    }

    public function forFile(FileAnalysis $file): string
    {
        if ($this->classifier->classifyFile($file) === Layer::Test) {
            return 'Pruebas automatizadas.';
        }

        if ($file->routes !== []) {
            return sprintf(
                'Define %d %s HTTP.',
                count($file->routes),
                Text::pluralize(count($file->routes), 'ruta', 'rutas'),
            );
        }

        if ($file->language === Language::Sql) {
            if ($file->tablesDefined !== []) {
                return sprintf('Script SQL que define %s.', Text::joinList(array_map(
                    static fn (string $table): string => '`' . $table . '`',
                    $file->tablesDefined,
                )));
            }

            return 'Script SQL de consultas o datos.';
        }

        if ($file->tablesDefined !== []) {
            return sprintf('Migración que crea %s.', Text::joinList(array_map(
                static fn (string $table): string => '`' . $table . '`',
                $file->tablesDefined,
            )));
        }

        if ($file->isBlade()) {
            return sprintf(
                'Plantilla Blade (vista) %s.',
                $this->quoted(Text::humanize(str_replace('.blade', '', $file->stem()))),
            );
        }

        return sprintf('Archivo %s.', $file->language->label());
    }

    /**
     * Nombre de tabla que Laravel deduce por convención (snake_case en plural).
     */
    public static function conventionalTable(string $className): string
    {
        $snake = mb_strtolower(implode('_', Text::words($className)));

        return match (true) {
            preg_match('/[^aeiou]y$/', $snake) === 1 => substr($snake, 0, -1) . 'ies',
            preg_match('/(s|x|z|ch|sh)$/', $snake) === 1 => $snake . 'es',
            default => $snake . 's',
        };
    }

    /**
     * Separa prefijos tecnológicos: "PdoResiduo" -> ["PDO", "Residuo"].
     *
     * @return array{0: ?string, 1: string}
     */
    private function technologyPrefix(string $name): array
    {
        foreach (self::TECHNOLOGIES as $prefix => $label) {
            $rest = substr($name, strlen($prefix));
            if (str_starts_with($name, $prefix) && $rest !== '' && preg_match('/^\p{Lu}/u', $rest) === 1) {
                return [$label, $rest];
            }
        }

        return [null, $name];
    }

    private function byLayer(TypeDefinition $type, string $path): string
    {
        $layer = $this->classifier->classifyType($type, $path);
        $subject = $this->subject($type->name, []);
        $publicMethods = count($type->publicMethods());
        $segments = array_map('mb_strtolower', explode('/', str_replace('\\', '/', $path)));

        if ($layer === Layer::Domain) {
            $isValueObject = array_intersect($segments, ['valueobject', 'valueobjects', 'value-objects', 'vo']) !== []
                || ($type->isFinal && $type->dependencies === [] && $publicMethods <= 6 && $type->tableName === null
                    && str_contains(implode('/', $segments), 'domain'));

            return $isValueObject
                ? sprintf('Objeto de valor inmutable que modela %s.', $subject)
                : sprintf('Entidad de dominio que modela %s.', $subject);
        }

        return match ($layer) {
            Layer::Controller => sprintf('Punto de entrada HTTP para %s.', $subject),
            Layer::UseCase => sprintf('Coordina la lógica de aplicación de %s.', $subject),
            Layer::Repository => sprintf('Gestiona la persistencia de %s.', $subject),
            Layer::Config => sprintf('Configura %s.', $subject),
            Layer::Test => sprintf('Pruebas automatizadas de %s.', $subject),
            default => $publicMethods === 0
                ? sprintf('Clase de soporte para %s.', $subject)
                : sprintf(
                    'Clase que agrupa %d %s públicos relacionados con %s.',
                    $publicMethods,
                    Text::pluralize($publicMethods, 'método', 'métodos'),
                    $subject,
                ),
        };
    }

    /**
     * @param list<string> $suffixes
     */
    private function subject(string $name, array $suffixes): string
    {
        foreach ($suffixes as $suffix) {
            if ($name !== $suffix && str_ends_with($name, $suffix)) {
                $name = substr($name, 0, -strlen($suffix));
                break;
            }
        }

        $humanized = Text::humanize($name);
        if ($humanized === '') {
            return mb_strtolower($name);
        }

        $words = explode(' ', $humanized);
        if (mb_strtoupper($words[0]) !== $words[0]) {
            $words[0] = Text::lcfirst($words[0]);
        }

        return implode(' ', $words);
    }

    private function fill(string $template, string $subject): string
    {
        return str_replace(['%Q', '%s'], [$this->quoted(Text::ucfirst($subject)), $subject], $template);
    }

    private function quoted(string $value): string
    {
        return '«' . $value . '»';
    }

    private function sentence(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return preg_match('/[.!?…]$/u', $text) === 1 ? $text : $text . '.';
    }
}
