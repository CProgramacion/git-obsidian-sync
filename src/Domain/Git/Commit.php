<?php

declare(strict_types=1);

namespace App\Domain\Git;

use DateTimeImmutable;

/**
 * Entidad Commit: identificada por su hash, inmutable una vez leída del repositorio.
 */
final readonly class Commit
{
    private ConventionalCommit $conventional;

    /**
     * @param list<FileChange> $changes
     */
    public function __construct(
        private CommitHash $hash,
        private string $authorName,
        private string $authorEmail,
        private DateTimeImmutable $authoredAt,
        private string $subject,
        private string $body = '',
        private array $changes = [],
    ) {
        $this->conventional = ConventionalCommit::parse($subject, $body);
    }

    public function hash(): CommitHash
    {
        return $this->hash;
    }

    public function authorName(): string
    {
        return $this->authorName;
    }

    public function authorEmail(): string
    {
        return $this->authorEmail;
    }

    public function authoredAt(): DateTimeImmutable
    {
        return $this->authoredAt;
    }

    public function subject(): string
    {
        return $this->subject;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return list<FileChange>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_values(array_unique(array_map(
            static fn (FileChange $change): string => $change->path,
            $this->changes,
        )));
    }

    public function conventional(): ConventionalCommit
    {
        return $this->conventional;
    }

    public function category(): ChangeCategory
    {
        return $this->conventional->category();
    }

    public function totalAdditions(): int
    {
        return array_sum(array_map(static fn (FileChange $c): int => $c->additions ?? 0, $this->changes));
    }

    public function totalDeletions(): int
    {
        return array_sum(array_map(static fn (FileChange $c): int => $c->deletions ?? 0, $this->changes));
    }

    public function isAuthoredBy(string $needle): bool
    {
        $needle = mb_strtolower(trim($needle));

        return $needle === ''
            || str_contains(mb_strtolower($this->authorName), $needle)
            || str_contains(mb_strtolower($this->authorEmail), $needle);
    }

    public function equals(self $other): bool
    {
        return $this->hash->equals($other->hash);
    }
}
