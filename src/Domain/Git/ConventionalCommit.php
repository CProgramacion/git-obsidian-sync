<?php

declare(strict_types=1);

namespace App\Domain\Git;

/**
 * Mensaje de commit interpretado según la especificación Conventional Commits 1.0.
 *
 * Los prefijos que no son tipos conocidos ("Respel: corrige el cálculo") no se tratan como
 * tipo, sino como {@see self::$prefix}: una pista de módulo muy habitual en equipos reales.
 */
final readonly class ConventionalCommit
{
    public const KNOWN_TYPES = [
        'feat', 'feature', 'fix', 'bugfix', 'hotfix', 'docs', 'doc', 'style', 'refactor', 'perf', 'test',
        'tests', 'build', 'ci', 'chore', 'revert', 'security', 'deps', 'release', 'wip', 'i18n', 'config',
    ];

    private const NOISE_PATTERN = '/^(wip|fixup!|squash!|amend!|typo|tmp|temp|\.|-|merge\b)/i';

    /**
     * @param list<string> $scopes
     */
    private function __construct(
        public ?string $type,
        public array $scopes,
        public bool $breaking,
        public string $description,
        public ?string $prefix = null,
    ) {
    }

    public static function parse(string $subject, string $body = ''): self
    {
        $subject = trim($subject);
        $breakingFooter = preg_match('/^BREAKING[ -]CHANGE:/m', $body) === 1;

        $pattern = '/^(?<type>[\p{L}][\p{L}\p{N}_-]*)(?:\((?<scope>[^()\r\n]*)\))?(?<bang>!?):\s+(?<desc>\S.*)$/u';
        if (preg_match($pattern, $subject, $m) !== 1) {
            return new self(null, [], $breakingFooter, $subject);
        }

        $type = mb_strtolower($m['type']);
        $hasScope = preg_match('/^[\p{L}][\p{L}\p{N}_-]*\(/u', $subject) === 1;

        if (!in_array($type, self::KNOWN_TYPES, true)) {
            if ($hasScope) {
                return new self(null, [], $breakingFooter, $subject);
            }

            return new self(null, [], $breakingFooter, trim($m['desc']), $m['type']);
        }

        $scopes = [];
        foreach (explode(',', $m['scope']) as $scope) {
            $scope = trim($scope);
            if ($scope !== '') {
                $scopes[] = $scope;
            }
        }

        return new self($type, $scopes, $m['bang'] === '!' || $breakingFooter, trim($m['desc']));
    }

    public function isConventional(): bool
    {
        return $this->type !== null;
    }

    public function category(): ChangeCategory
    {
        return $this->type !== null
            ? ChangeCategory::fromType($this->type)
            : ChangeCategory::infer($this->description);
    }

    /**
     * Pistas de módulo explícitas del autor: scopes de Conventional Commits o prefijo "Modulo:".
     *
     * @return list<string>
     */
    public function moduleHints(): array
    {
        return $this->prefix === null ? $this->scopes : [$this->prefix];
    }

    /**
     * Commits sin valor informativo (wip, fixup!, typo...) que se resumen en lugar de listarse.
     */
    public function isNoise(): bool
    {
        $description = trim($this->description);

        return $this->type === 'wip'
            || preg_match(self::NOISE_PATTERN, $description) === 1
            || mb_strlen($description) < 3;
    }
}
