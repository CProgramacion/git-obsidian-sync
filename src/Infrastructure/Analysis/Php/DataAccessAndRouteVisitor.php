<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Php;

use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\RouteDefinition;
use App\Infrastructure\Analysis\Sql\SqlInspector;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitorAbstract;

/**
 * Recorre el AST buscando acceso a datos (DB::, Schema::, new PDO, SQL literal) y rutas de Laravel
 * (Route::get/post/..., resource, prefix()->group(), Route::group(['prefix' => ...])).
 */
final class DataAccessAndRouteVisitor extends NodeVisitorAbstract
{
    private const ROUTE_VERBS = [
        'get', 'post', 'put', 'patch', 'delete', 'options', 'any', 'match',
        'resource', 'apiresource', 'view', 'redirect',
    ];

    private const DB_QUERY_METHODS = [
        'select',
        'selectone',
        'insert',
        'update',
        'delete',
        'statement',
        'unprepared',
        'raw',
    ];

    private const PREFIX_ATTRIBUTE = 'gitObsidianPrefix';
    private const CONSUMED_ATTRIBUTE = 'gitObsidianConsumed';

    /** @var list<DataAccess> */
    public array $accesses = [];

    /** @var list<RouteDefinition> */
    public array $routes = [];

    /** @var list<string> */
    public array $tablesDefined = [];

    /** @var list<string> */
    public array $tablesReferenced = [];

    /** @var list<string> */
    public array $sqlFragments = [];

    /** @var list<string> */
    private array $prefixes;

    public function __construct(private readonly SqlInspector $sql, string $basePrefix = '')
    {
        $this->prefixes = [trim($basePrefix, '/')];
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
            $this->staticCall($node, $node->class->getLast(), $node->name->toString());
        }

        if ($node instanceof MethodCall && $node->name instanceof Identifier) {
            $this->methodCall($node, strtolower($node->name->toString()));
        }

        if ($node instanceof New_ && $node->class instanceof Name && strtolower($node->class->getLast()) === 'pdo') {
            $this->accesses[] = new DataAccess(DataAccessKind::Pdo, $node->getStartLine(), 'new PDO(...)');
        }

        if (
            ($node instanceof String_ || $node instanceof InterpolatedString)
            && $node->getAttribute(self::CONSUMED_ATTRIBUTE) !== true
        ) {
            $this->literal($node);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node->getAttribute(self::PREFIX_ATTRIBUTE) === true && count($this->prefixes) > 1) {
            array_pop($this->prefixes);
        }

        return null;
    }

    private function staticCall(StaticCall $node, string $class, string $method): void
    {
        $lower = strtolower($method);

        if ($class === 'DB') {
            $this->dbCall($node, $lower, $method);

            return;
        }

        if ($class === 'Schema') {
            $table = PhpNodeHelper::stringValue($this->argument($node, 0));
            if ($table !== null && in_array($lower, ['create', 'table', 'drop', 'dropifexists', 'rename'], true)) {
                if ($lower === 'create') {
                    $this->tablesDefined[] = $table;
                } else {
                    $this->tablesReferenced[] = $table;
                }
                $this->accesses[] = new DataAccess(
                    DataAccessKind::Schema,
                    $node->getStartLine(),
                    sprintf("Schema::%s('%s')", $method, $table),
                    [$table],
                );
            }

            return;
        }

        if ($class !== 'Route') {
            return;
        }

        if ($lower === 'group') {
            $options = $this->argument($node, 0);
            if ($options instanceof Array_) {
                $this->pushPrefix($node, $this->arrayString($options, 'prefix') ?? '');
            }

            return;
        }

        if (in_array($lower, self::ROUTE_VERBS, true)) {
            $this->route($node, $lower, $this->currentPrefix());
        }
    }

    private function methodCall(MethodCall $node, string $method): void
    {
        if (!$this->isRouteChain($node->var)) {
            return;
        }

        $prefix = $this->join($this->currentPrefix(), $this->chainPrefix($node->var));

        if ($method === 'group') {
            $this->pushPrefix($node, $this->chainPrefix($node->var));

            return;
        }

        if (in_array($method, self::ROUTE_VERBS, true)) {
            $this->route($node, $method, $prefix);
        }
    }

    private function dbCall(StaticCall $node, string $lower, string $method): void
    {
        $first = $this->argument($node, 0);
        $value = PhpNodeHelper::stringValue($first);
        $tables = [];
        $detail = '';

        if ($lower === 'table' && $value !== null) {
            $tables = [$value];
            $detail = "'" . $value . "'";
        } elseif ($value !== null && in_array($lower, self::DB_QUERY_METHODS, true)) {
            $tables = $this->sql->referencedTables($value);
            $detail = "'" . $this->sql->snippet($value, 40) . "'";
            $this->sqlFragments[] = $value;
            $first?->setAttribute(self::CONSUMED_ATTRIBUTE, true);
            $this->tablesReferenced = [...$this->tablesReferenced, ...$tables];
        }

        $this->accesses[] = new DataAccess(
            DataAccessKind::DbFacade,
            $node->getStartLine(),
            sprintf('DB::%s(%s)', $method, $detail),
            $tables,
        );
    }

    private function literal(String_|InterpolatedString $node): void
    {
        $value = PhpNodeHelper::stringValue($node);
        if ($value === null || !$this->sql->isStatement($value)) {
            return;
        }

        $tables = $this->sql->referencedTables($value);
        $this->sqlFragments[] = $value;
        $this->tablesReferenced = [...$this->tablesReferenced, ...$tables];
        $this->accesses[] = new DataAccess(
            DataAccessKind::RawSql,
            $node->getStartLine(),
            $this->sql->snippet($value),
            $tables,
        );
    }

    private function route(StaticCall|MethodCall $node, string $verb, string $prefix): void
    {
        $index = $verb === 'match' ? 1 : 0;
        $path = PhpNodeHelper::stringValue($this->argument($node, $index));
        if ($path === null) {
            return;
        }

        [$controller, $action] = $this->action($this->argument($node, $index + 1));
        if (in_array($verb, ['resource', 'apiresource'], true)) {
            $controller ??= PhpNodeHelper::stringValue($this->argument($node, $index + 1));
            $action = null;
        }

        $method = match ($verb) {
            'resource', 'apiresource' => 'RESOURCE',
            'view' => 'GET',
            'any', 'redirect' => 'ANY',
            'match' => $this->matchMethods($this->argument($node, 0)),
            default => strtoupper($verb),
        };

        $this->routes[] = new RouteDefinition(
            $method,
            '/' . $this->join($prefix, $path),
            $controller,
            $action,
            $node->getStartLine(),
        );
    }

    /**
     * @return array{0: ?string, 1: ?string} controlador (nombre completo) y acción
     */
    private function action(?Expr $action): array
    {
        if ($action instanceof Array_) {
            $items = array_values(array_filter($action->items, static fn (?ArrayItem $item): bool => $item !== null));
            $class = $items[0]->value ?? null;
            $method = PhpNodeHelper::stringValue($items[1]->value ?? null);

            if ($class instanceof ClassConstFetch && $class->class instanceof Name) {
                return [ltrim($class->class->toString(), '\\'), $method];
            }
        }

        if ($action instanceof ClassConstFetch && $action->class instanceof Name) {
            return [ltrim($action->class->toString(), '\\'), '__invoke'];
        }

        $string = PhpNodeHelper::stringValue($action);
        if ($string !== null && str_contains($string, '@')) {
            [$controller, $method] = explode('@', $string, 2);

            return [$controller, $method];
        }

        return [null, null];
    }

    private function matchMethods(?Expr $methods): string
    {
        if (!$methods instanceof Array_) {
            return 'ANY';
        }

        $verbs = [];
        foreach ($methods->items as $item) {
            $value = PhpNodeHelper::stringValue($item?->value);
            if ($value !== null) {
                $verbs[] = strtoupper($value);
            }
        }

        return $verbs === [] ? 'ANY' : implode('|', $verbs);
    }

    private function isRouteChain(Expr $expression): bool
    {
        while ($expression instanceof MethodCall) {
            $expression = $expression->var;
        }

        return $expression instanceof StaticCall
            && $expression->class instanceof Name
            && $expression->class->getLast() === 'Route';
    }

    private function chainPrefix(Expr $expression): string
    {
        $prefixes = [];

        while (true) {
            if (
                ($expression instanceof MethodCall || $expression instanceof StaticCall)
                && $expression->name instanceof Identifier
                && strtolower($expression->name->toString()) === 'prefix'
            ) {
                $value = PhpNodeHelper::stringValue($this->argument($expression, 0));
                if ($value !== null) {
                    array_unshift($prefixes, $value);
                }
            }

            if (!$expression instanceof MethodCall) {
                break;
            }

            $expression = $expression->var;
        }

        return $this->join(...$prefixes);
    }

    private function pushPrefix(Node $node, string $prefix): void
    {
        $this->prefixes[] = $this->join($this->currentPrefix(), $prefix);
        $node->setAttribute(self::PREFIX_ATTRIBUTE, true);
    }

    private function currentPrefix(): string
    {
        return (string) end($this->prefixes);
    }

    private function arrayString(Array_ $array, string $key): ?string
    {
        foreach ($array->items as $item) {
            if ($item !== null && PhpNodeHelper::stringValue($item->key) === $key) {
                return PhpNodeHelper::stringValue($item->value);
            }
        }

        return null;
    }

    private function argument(StaticCall|MethodCall $call, int $index): ?Expr
    {
        $argument = $call->args[$index] ?? null;

        return $argument instanceof Arg ? $argument->value : null;
    }

    private function join(string ...$segments): string
    {
        $parts = [];
        foreach ($segments as $segment) {
            $segment = trim($segment, '/');
            if ($segment !== '') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }
}
