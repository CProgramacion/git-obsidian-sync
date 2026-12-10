<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Php;

use App\Domain\Code\MethodInfo;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeFinder;

/**
 * Convierte un nodo de clase/interfaz/trait/enum (con nombres ya resueltos) en un TypeDefinition.
 */
final readonly class TypeDefinitionBuilder
{
    public function __construct(
        private ComplexityCalculator $complexity = new ComplexityCalculator(),
        private NodeFinder $finder = new NodeFinder(),
    ) {
    }

    public function build(ClassLike $node): ?TypeDefinition
    {
        if ($node->name === null) {
            return null;
        }

        $shortName = $node->name->toString();
        $fullName = ltrim($node->namespacedName?->toString() ?? $shortName, '\\');
        $isInterface = $node instanceof Interface_;

        $methods = [];
        $dependencies = [];
        foreach ($node->getMethods() as $method) {
            $methods[] = $this->method($method, $isInterface);

            if (strtolower($method->name->toString()) === '__construct') {
                foreach ($method->params as $param) {
                    foreach (PhpNodeHelper::classNames($param->type) as $class) {
                        $dependencies[] = $class;
                    }
                }
            }
        }

        $dependencies = array_values(array_unique($dependencies));
        $references = array_values(array_diff($this->references($node, $fullName), $dependencies));
        $start = max(1, $node->getStartLine());

        return new TypeDefinition(
            $shortName,
            $fullName,
            $this->kind($node),
            $node instanceof Class_ ? $node->extends?->toString() : null,
            $this->implements($node),
            $methods,
            $dependencies,
            $references,
            $this->tableName($node),
            $node instanceof Class_ && $node->isAbstract(),
            $node instanceof Class_ && $node->isFinal(),
            $start,
            max($start, $node->getEndLine()),
            PhpNodeHelper::docSummary($node->getDocComment()),
        );
    }

    private function method(ClassMethod $method, bool $isInterface): MethodInfo
    {
        $start = max(1, $method->getStartLine());

        return new MethodInfo(
            $method->name->toString(),
            match (true) {
                $method->isPrivate() => Visibility::Private,
                $method->isProtected() => Visibility::Protected,
                default => Visibility::Public,
            },
            PhpNodeHelper::parameters($method->params),
            PhpNodeHelper::typeToString($method->returnType),
            $start,
            max($start, $method->getEndLine()),
            $this->complexity->calculate($method->stmts),
            $method->isStatic(),
            $method->isAbstract() || $isInterface || $method->stmts === null,
            PhpNodeHelper::docSummary($method->getDocComment()),
        );
    }

    private function kind(ClassLike $node): TypeKind
    {
        return match (true) {
            $node instanceof Interface_ => TypeKind::InterfaceType,
            $node instanceof Trait_ => TypeKind::TraitType,
            $node instanceof Enum_ => TypeKind::EnumType,
            default => TypeKind::ClassType,
        };
    }

    /**
     * @return list<string>
     */
    private function implements(ClassLike $node): array
    {
        $names = match (true) {
            $node instanceof Class_, $node instanceof Enum_ => $node->implements,
            $node instanceof Interface_ => $node->extends,
            default => [],
        };

        return array_values(array_map(static fn (Name $name): string => ltrim($name->toString(), '\\'), $names));
    }

    /**
     * Tipos usados mediante new, llamadas estáticas, constantes de clase, instanceof o parámetros.
     *
     * @return list<string>
     */
    private function references(ClassLike $node, string $self): array
    {
        $references = [];

        $usages = $this->finder->find($node->stmts, static fn (Node $n): bool => $n instanceof New_
            || $n instanceof StaticCall
            || $n instanceof ClassConstFetch
            || $n instanceof Instanceof_
            || $n instanceof StaticPropertyFetch);

        foreach ($usages as $usage) {
            if (
                ($usage instanceof New_ || $usage instanceof StaticCall || $usage instanceof ClassConstFetch
                    || $usage instanceof Instanceof_ || $usage instanceof StaticPropertyFetch)
                && $usage->class instanceof Name
            ) {
                $references[] = ltrim($usage->class->toString(), '\\');
            }
        }

        foreach ($node->getMethods() as $method) {
            foreach ($method->params as $param) {
                foreach (PhpNodeHelper::classNames($param->type) as $class) {
                    $references[] = $class;
                }
            }
        }

        $references = array_filter(
            array_unique($references),
            static fn (string $name): bool => $name !== $self && !PhpNodeHelper::isSpecialClass($name),
        );
        sort($references);

        return $references;
    }

    private function tableName(ClassLike $node): ?string
    {
        foreach ($node->stmts as $statement) {
            if (!$statement instanceof Property) {
                continue;
            }

            foreach ($statement->props as $property) {
                if ($property->name->toString() === 'table' && $property->default instanceof String_) {
                    return $property->default->value;
                }
            }
        }

        return null;
    }
}
