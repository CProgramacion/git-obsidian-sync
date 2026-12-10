<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis;

use App\Application\Port\CodeAnalyzerInterface;
use App\Domain\Code\CodeMarker;
use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\RouteDefinition;
use App\Infrastructure\Analysis\Php\ComplexityCalculator;
use App\Infrastructure\Analysis\Php\DataAccessAndRouteVisitor;
use App\Infrastructure\Analysis\Php\PhpNodeHelper;
use App\Infrastructure\Analysis\Php\TypeDefinitionBuilder;
use App\Infrastructure\Analysis\Sql\SqlInspector;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpToken;

/**
 * Analizador de PHP basado en el AST de nikic/php-parser: clases, namespaces, métodos y su
 * visibilidad, imports (use), inyección por constructor, complejidad ciclomática, rutas de
 * Laravel y Symfony, migraciones y accesos directos a base de datos.
 */
final readonly class PhpAstCodeAnalyzer implements CodeAnalyzerInterface
{
    private Parser $parser;

    public function __construct(
        private SqlInspector $sql = new SqlInspector(),
        private MarkerExtractor $markers = new MarkerExtractor(),
        private TypeDefinitionBuilder $types = new TypeDefinitionBuilder(),
        private ComplexityCalculator $complexity = new ComplexityCalculator(),
    ) {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
    }

    public function supports(string $path): bool
    {
        return str_ends_with(strtolower($path), '.php');
    }

    public function analyze(string $path, string $contents): FileAnalysis
    {
        $lines = substr_count($contents, "\n") + 1;

        if (str_ends_with(strtolower($path), '.blade.php')) {
            return $this->analyzeBlade($path, $contents, $lines);
        }

        $markers = $this->phpMarkers($contents);

        try {
            $ast = $this->parser->parse($contents) ?? [];
        } catch (Error $error) {
            return new FileAnalysis(
                $path,
                Language::Php,
                markers: $markers,
                linesOfCode: $lines,
                parseError: $error->getMessage(),
            );
        }

        $ast = (new NodeTraverser(new NameResolver()))->traverse($ast);
        $finder = new NodeFinder();

        $types = [];
        $routes = [];
        foreach ($finder->findInstanceOf($ast, ClassLike::class) as $classNode) {
            $type = $this->types->build($classNode);
            if ($type === null) {
                continue;
            }

            $types[] = $type;
            if ($classNode instanceof Class_) {
                $routes = [...$routes, ...$this->attributeRoutes($classNode, $type->fullName)];
            }
        }

        $visitor = new DataAccessAndRouteVisitor($this->sql, $this->basePrefix($path));
        (new NodeTraverser($visitor))->traverse($ast);

        return new FileAnalysis(
            $path,
            Language::Php,
            namespace: $finder->findFirstInstanceOf($ast, Namespace_::class)?->name?->toString(),
            imports: $this->imports($finder, $ast),
            types: $types,
            functions: $this->functions($finder, $ast),
            markers: $markers,
            dataAccesses: $this->dedupe($visitor->accesses),
            routes: [...$routes, ...$visitor->routes],
            tablesDefined: $this->unique($visitor->tablesDefined),
            tablesReferenced: $this->unique($visitor->tablesReferenced),
            dialectHints: $this->sql->dialectHints(implode("\n", $visitor->sqlFragments)),
            linesOfCode: $lines,
        );
    }

    /**
     * @return list<CodeMarker>
     */
    private function phpMarkers(string $contents): array
    {
        $markers = [];

        foreach (PhpToken::tokenize($contents) as $token) {
            if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                $markers = [...$markers, ...$this->markers->fromComment($token->text, $token->line)];
            }
        }

        return $markers;
    }

    /**
     * Las vistas Blade no son PHP puro: se analizan con expresiones regulares.
     */
    private function analyzeBlade(string $path, string $contents, int $lines): FileAnalysis
    {
        $markers = [];
        if (preg_match_all('/\{\{--[\s\S]*?--\}\}|<!--[\s\S]*?-->/', $contents, $comments, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($comments[0] as [$comment, $offset]) {
                $line = substr_count($contents, "\n", 0, $offset) + 1;
                $markers = [...$markers, ...$this->markers->fromComment($comment, $line)];
            }
        }

        $accesses = [];
        if (
            preg_match_all(
                "/\\bDB::(\\w+)\\s*\\(\\s*(?:['\"]([^'\"]+)['\"])?/",
                $contents,
                $calls,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
            ) > 0
        ) {
            foreach ($calls as $call) {
                $method = $call[1][0];
                $argument = isset($call[2]) && $call[2][1] >= 0 ? $call[2][0] : null;
                $tables = match (true) {
                    $argument === null => [],
                    strtolower($method) === 'table' => [$argument],
                    default => $this->sql->referencedTables($argument),
                };

                $accesses[] = new DataAccess(
                    DataAccessKind::DbFacade,
                    substr_count($contents, "\n", 0, $call[0][1]) + 1,
                    sprintf(
                        'DB::%s(%s)',
                        $method,
                        $argument === null ? '' : "'" . $this->sql->snippet($argument, 40) . "'",
                    ),
                    $tables,
                );
            }
        }

        return new FileAnalysis($path, Language::Php, markers: $markers, dataAccesses: $accesses, linesOfCode: $lines);
    }

    /**
     * @param array<Node> $ast
     * @return list<string>
     */
    private function imports(NodeFinder $finder, array $ast): array
    {
        $imports = [];

        foreach ($finder->findInstanceOf($ast, Use_::class) as $use) {
            foreach ($use->uses as $item) {
                $imports[] = ltrim($item->name->toString(), '\\');
            }
        }

        foreach ($finder->findInstanceOf($ast, GroupUse::class) as $group) {
            foreach ($group->uses as $item) {
                $imports[] = ltrim($group->prefix->toString() . '\\' . $item->name->toString(), '\\');
            }
        }

        return $this->unique($imports);
    }

    /**
     * @param array<Node> $ast
     * @return list<FunctionInfo>
     */
    private function functions(NodeFinder $finder, array $ast): array
    {
        $functions = [];

        foreach ($finder->findInstanceOf($ast, Function_::class) as $function) {
            $start = max(1, $function->getStartLine());
            $functions[] = new FunctionInfo(
                $function->name->toString(),
                PhpNodeHelper::parameters($function->params),
                PhpNodeHelper::typeToString($function->returnType),
                $start,
                max($start, $function->getEndLine()),
                $this->complexity->calculate($function->stmts),
                summary: PhpNodeHelper::docSummary($function->getDocComment()),
            );
        }

        return $functions;
    }

    /**
     * Rutas declaradas con atributos #[Route] de Symfony.
     *
     * @return list<RouteDefinition>
     */
    private function attributeRoutes(Class_ $class, string $fullName): array
    {
        $prefix = '';
        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($this->isRouteAttribute($attribute)) {
                    $prefix = $this->attributePath($attribute) ?? '';
                }
            }
        }

        $routes = [];
        foreach ($class->getMethods() as $method) {
            foreach ($method->attrGroups as $group) {
                foreach ($group->attrs as $attribute) {
                    $path = $this->isRouteAttribute($attribute) ? $this->attributePath($attribute) : null;
                    if ($path === null) {
                        continue;
                    }

                    foreach ($this->attributeMethods($attribute) as $verb) {
                        $routes[] = new RouteDefinition(
                            $verb,
                            '/' . trim(trim($prefix, '/') . '/' . trim($path, '/'), '/'),
                            $fullName,
                            $method->name->toString(),
                            $attribute->getStartLine(),
                        );
                    }
                }
            }
        }

        return $routes;
    }

    private function isRouteAttribute(Attribute $attribute): bool
    {
        return $attribute->name->getLast() === 'Route';
    }

    private function attributePath(Attribute $attribute): ?string
    {
        foreach ($attribute->args as $index => $argument) {
            if (($argument->name === null && $index === 0) || $argument->name?->toString() === 'path') {
                return PhpNodeHelper::stringValue($argument->value);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function attributeMethods(Attribute $attribute): array
    {
        foreach ($attribute->args as $argument) {
            if ($argument instanceof Arg && $argument->name?->toString() === 'methods') {
                if ($argument->value instanceof Array_) {
                    $methods = [];
                    foreach ($argument->value->items as $item) {
                        $value = PhpNodeHelper::stringValue($item?->value);
                        if ($value !== null) {
                            $methods[] = strtoupper($value);
                        }
                    }

                    return $methods === [] ? ['ANY'] : $methods;
                }

                $single = PhpNodeHelper::stringValue($argument->value);

                return [$single === null ? 'ANY' : strtoupper($single)];
            }
        }

        return ['ANY'];
    }

    /**
     * Las consultas SQL pasadas a DB:: se registran una sola vez (como fachada DB::).
     *
     * @param list<DataAccess> $accesses
     * @return list<DataAccess>
     */
    private function dedupe(array $accesses): array
    {
        $facadeLines = [];
        foreach ($accesses as $access) {
            if ($access->kind === DataAccessKind::DbFacade) {
                $facadeLines[$access->line] = true;
            }
        }

        return array_values(array_filter(
            $accesses,
            static fn (DataAccess $a): bool => $a->kind !== DataAccessKind::RawSql || !isset($facadeLines[$a->line]),
        ));
    }

    private function basePrefix(string $path): string
    {
        return preg_match('#(^|/)routes/api\.php$#', str_replace('\\', '/', $path)) === 1 ? 'api' : '';
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function unique(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }
}
