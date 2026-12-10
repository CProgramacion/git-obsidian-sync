<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis\Php;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\AssignOp\Coalesce as CoalesceAssign;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\LogicalXor;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Complejidad ciclomática de McCabe: 1 + puntos de decisión (if, elseif, bucles, case, catch,
 * ternarios, ??, &&, ||, brazos de match). Las closures y clases anidadas cuentan aparte.
 */
final class ComplexityCalculator
{
    private const DECISIONS = [
        If_::class, ElseIf_::class, For_::class, Foreach_::class, While_::class, Do_::class, Catch_::class,
        Ternary::class, Coalesce::class, CoalesceAssign::class, BooleanAnd::class, BooleanOr::class,
        LogicalAnd::class, LogicalOr::class, LogicalXor::class,
    ];

    private const NESTED_UNITS = [Closure::class, ArrowFunction::class, Function_::class, ClassLike::class];

    /**
     * @param array<Node>|null $statements
     */
    public function calculate(?array $statements): int
    {
        if ($statements === null || $statements === []) {
            return 1;
        }

        $counter = new class (self::DECISIONS, self::NESTED_UNITS) extends NodeVisitorAbstract {
            public int $decisions = 0;

            /**
             * @param list<class-string<Node>> $decisionTypes
             * @param list<class-string<Node>> $nestedUnits
             */
            public function __construct(private readonly array $decisionTypes, private readonly array $nestedUnits)
            {
            }

            public function enterNode(Node $node): ?int
            {
                foreach ($this->nestedUnits as $unit) {
                    if ($node instanceof $unit) {
                        return NodeVisitor::DONT_TRAVERSE_CHILDREN;
                    }
                }

                foreach ($this->decisionTypes as $type) {
                    if ($node instanceof $type) {
                        $this->decisions++;

                        return null;
                    }
                }

                if (
                    ($node instanceof Case_ && $node->cond !== null)
                    || ($node instanceof MatchArm && $node->conds !== null)
                ) {
                    $this->decisions++;
                }

                return null;
            }
        };

        (new NodeTraverser($counter))->traverse($statements);

        return 1 + $counter->decisions;
    }
}
