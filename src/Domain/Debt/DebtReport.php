<?php

declare(strict_types=1);

namespace App\Domain\Debt;

/**
 * Colección inmutable de hallazgos, deduplicada y ordenada por severidad (de crítica a baja).
 */
final readonly class DebtReport
{
    /**
     * @param list<DebtItem> $items
     */
    private function __construct(private array $items)
    {
    }

    /**
     * @param list<DebtItem> $items
     */
    public static function fromItems(array $items): self
    {
        $unique = [];
        foreach ($items as $item) {
            $unique[$item->id()] ??= $item;
        }

        $sorted = array_values($unique);
        usort($sorted, static fn (DebtItem $a, DebtItem $b): int => [
            $b->severity->weight(),
            $a->path,
            $a->line ?? 0,
            $a->message,
        ] <=> [
            $a->severity->weight(),
            $b->path,
            $b->line ?? 0,
            $b->message,
        ]);

        return new self($sorted);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @return list<DebtItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @return array<string, int> valor de severidad => número de hallazgos (todas las severidades)
     */
    public function countBySeverity(): array
    {
        $counts = [];
        foreach (DebtSeverity::ordered() as $severity) {
            $counts[$severity->value] = 0;
        }

        foreach ($this->items as $item) {
            $counts[$item->severity->value] = ($counts[$item->severity->value] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param callable(DebtItem): bool $predicate
     */
    public function filter(callable $predicate): self
    {
        return new self(array_values(array_filter($this->items, $predicate)));
    }

    /**
     * @param list<string> $paths
     */
    public function forPaths(array $paths): self
    {
        $lookup = array_fill_keys($paths, true);

        return $this->filter(static fn (DebtItem $item): bool => isset($lookup[$item->path]));
    }

    public function merge(self $other): self
    {
        return self::fromItems([...$this->items, ...$other->items]);
    }

    public function highestSeverity(): ?DebtSeverity
    {
        return $this->items[0]->severity ?? null;
    }

    public function hasAtLeast(DebtSeverity $threshold): bool
    {
        foreach ($this->items as $item) {
            if ($item->severity->isAtLeast($threshold)) {
                return true;
            }
        }

        return false;
    }
}
