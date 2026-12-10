<?php

declare(strict_types=1);

namespace App\Infrastructure\Analysis;

use App\Application\Port\CodeAnalyzerInterface;
use App\Domain\Code\ApiCall;
use App\Domain\Code\DataAccess;
use App\Domain\Code\DataAccessKind;
use App\Domain\Code\FileAnalysis;
use App\Domain\Code\FunctionInfo;
use App\Domain\Code\Language;
use App\Domain\Code\MethodInfo;
use App\Domain\Code\TypeDefinition;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Infrastructure\Analysis\Script\ScannedSource;
use App\Infrastructure\Analysis\Script\SourceScanner;
use App\Infrastructure\Analysis\Sql\SqlInspector;

/**
 * Analizador secundario para TypeScript/JavaScript y React (.ts, .tsx, .js, .jsx) basado en
 * expresiones regulares sobre el código con comentarios y cadenas enmascarados: imports,
 * clases y métodos, interfaces y tipos, funciones, componentes, hooks, llamadas HTTP y SQL.
 */
final readonly class TypeScriptRegexAnalyzer implements CodeAnalyzerInterface
{
    private const RESERVED = [
        'if', 'for', 'while', 'switch', 'catch', 'function', 'return', 'super', 'with', 'typeof', 'new', 'else',
        'do', 'try', 'await', 'delete', 'void', 'yield', 'import', 'export',
    ];

    private const CLASS_PATTERN = '/\b(?:export\s+)?(?:default\s+)?(?:abstract\s+)?class\s+'
        . '([A-Za-z_$][\w$]*)\s*(?:<[^>{]*>)?\s*'
        . '(?:extends\s+([A-Za-z_$][\w$.]*)\s*(?:<[^>{]*>)?\s*)?'
        . '(?:implements\s+([A-Za-z_$][\w$.,<>\s]*?))?\s*\{/';

    private const FUNCTION_PATTERN = '/\b(export\s+)?(default\s+)?(?:async\s+)?function\s*\*?\s*'
        . '([A-Za-z_$][\w$]*)\s*(?:<[^>(]*>)?\s*\(/';

    private const ARROW_PATTERN = '/\b(export\s+)?(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*(?::\s*[^=;]+?)?\s*=\s*'
        . '(?:async\s+)?(?:(?:React\s*\.\s*)?(?:memo|forwardRef)\s*\(\s*)?(?:async\s+)?'
        . '(?:(function)\b[^(]*\(|(?:<[^>(]*>)?\s*\(|([A-Za-z_$][\w$]*)\s*=>)/';

    private const HTTP_METHOD_PATTERN = '/\b[A-Za-z_$][\w$]*\s*\.\s*(get|post|put|patch|delete)\s*'
        . '(?:<[^>()]*>)?\s*\(/i';

    private const METHOD_PATTERN = '/^[ \t]*('
        . '(?:(?:public|private|protected|static|async|readonly|override|abstract|get|set)\s+)*'
        . ')(#?[A-Za-z_$][\w$]*)\s*(?:<[^>()]*>)?\s*\(/m';

    public function __construct(
        private SourceScanner $scanner = new SourceScanner(),
        private SqlInspector $sql = new SqlInspector(),
        private MarkerExtractor $markers = new MarkerExtractor(),
    ) {
    }

    public function supports(string $path): bool
    {
        $lower = strtolower($path);

        return preg_match('/\.(ts|tsx|mts|cts|js|jsx|mjs|cjs)$/', $lower) === 1
            && !str_ends_with($lower, '.d.ts')
            && !str_contains($lower, '.min.');
    }

    public function analyze(string $path, string $contents): FileAnalysis
    {
        $source = $this->scanner->scan(str_replace("\r\n", "\n", $contents));
        $isJsx = preg_match('/\.(tsx|jsx)$/i', $path) === 1;

        [$classes, $classRanges] = $this->classes($source);

        $markers = [];
        foreach ($source->comments as [$comment, $offset]) {
            $markers = [...$markers, ...$this->markers->fromComment($comment, $source->lineAt($offset))];
        }

        [$accesses, $tables, $sqlTexts] = $this->sqlStrings($source);

        return new FileAnalysis(
            $path,
            Language::fromPath($path),
            imports: $this->imports($source),
            types: [...$classes, ...$this->declarations($source)],
            functions: $this->functions($source, $classRanges, $isJsx),
            markers: $markers,
            dataAccesses: $accesses,
            apiCalls: $this->apiCalls($source),
            tablesReferenced: $tables,
            dialectHints: $this->sql->dialectHints(implode("\n", $sqlTexts)),
            linesOfCode: substr_count($contents, "\n") + 1,
        );
    }

    /**
     * @return list<string>
     */
    private function imports(ScannedSource $source): array
    {
        $imports = [];

        foreach ($source->strings as [$content, $offset]) {
            $before = substr($source->masked, max(0, $offset - 60), min(60, $offset));
            if (
                preg_match('/(?:\bfrom|\bimport|\brequire\s*\(|\bimport\s*\()\s*$/', $before) === 1
                && $content !== ''
            ) {
                $imports[$content] = true;
            }
        }

        return array_map('strval', array_keys($imports));
    }

    /**
     * @return array{0: list<TypeDefinition>, 1: list<array{0: int, 1: int}>}
     */
    private function classes(ScannedSource $source): array
    {
        if (preg_match_all(self::CLASS_PATTERN, $source->masked, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return [[], []];
        }

        $types = [];
        $ranges = [];

        foreach ($matches as $match) {
            $brace = $match[0][1] + strlen($match[0][0]) - 1;
            $end = $source->matching($brace) ?? strlen($source->masked) - 1;
            $ranges[] = [$brace, $end];

            $methods = $this->methods($source, $brace + 1, $end);
            $dependencies = [];
            foreach ($methods as [$method, $parameters]) {
                if ($method->name === 'constructor') {
                    foreach ($parameters as $parameter) {
                        if (preg_match('/:\s*([A-Z][\w$.]*)/', $parameter, $type) === 1) {
                            $dependencies[] = $type[1];
                        }
                    }
                }
            }

            $implements = [];
            if (isset($match[3]) && $match[3][1] >= 0) {
                foreach (explode(',', preg_replace('/<[^>]*>/', '', $match[3][0]) ?? '') as $interface) {
                    if (trim($interface) !== '') {
                        $implements[] = trim($interface);
                    }
                }
            }

            $types[] = new TypeDefinition(
                $match[1][0],
                $match[1][0],
                TypeKind::ClassType,
                isset($match[2]) && $match[2][1] >= 0 && $match[2][0] !== '' ? $match[2][0] : null,
                $implements,
                array_map(static fn (array $entry): MethodInfo => $entry[0], $methods),
                array_values(array_unique($dependencies)),
                isAbstract: str_contains($match[0][0], 'abstract '),
                startLine: $source->lineAt($match[0][1]),
                endLine: $source->lineAt($end),
            );
        }

        return [$types, $ranges];
    }

    /**
     * @return list<array{0: MethodInfo, 1: list<string>}>
     */
    private function methods(ScannedSource $source, int $bodyStart, int $bodyEnd): array
    {
        $body = substr($source->masked, $bodyStart, max(0, $bodyEnd - $bodyStart));

        if (preg_match_all(self::METHOD_PATTERN, $body, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $methods = [];
        foreach ($matches as $match) {
            $name = $match[2][0];
            $relative = $match[0][1];

            if (in_array($name, self::RESERVED, true) || $this->depth(substr($body, 0, $relative)) !== 0) {
                continue;
            }

            $open = $bodyStart + $relative + strlen($match[0][0]) - 1;
            $close = $source->matching($open);
            if ($close === null) {
                continue;
            }

            [$returnType, $blockStart] = $this->signatureTail($source, $close);
            $blockEnd = $blockStart === null ? $close : ($source->matching($blockStart) ?? $close);
            $modifiers = $match[1][0];
            $parameters = $this->parameters(substr($source->original, $open + 1, $close - $open - 1));
            $start = $source->lineAt($bodyStart + $relative);

            $methods[] = [new MethodInfo(
                $name,
                match (true) {
                    str_contains($modifiers, 'private') || str_starts_with($name, '#') => Visibility::Private,
                    str_contains($modifiers, 'protected') => Visibility::Protected,
                    default => Visibility::Public,
                },
                $parameters,
                $returnType,
                $start,
                max($start, $source->lineAt($blockEnd)),
                $this->complexity(substr($source->masked, $close, $blockEnd - $close)),
                str_contains($modifiers, 'static'),
                $blockStart === null,
            ), $parameters];
        }

        return $methods;
    }

    /**
     * @return list<TypeDefinition>
     */
    private function declarations(ScannedSource $source): array
    {
        $patterns = [
            '/\b(?:export\s+)?(?:declare\s+)?interface\s+([A-Za-z_$][\w$]*)/' => TypeKind::InterfaceType,
            '/\b(?:export\s+)?type\s+([A-Z][\w$]*)\s*(?:<[^>=]*>)?\s*=/' => TypeKind::TypeAlias,
            '/\b(?:export\s+)?(?:declare\s+)?(?:const\s+)?enum\s+([A-Za-z_$][\w$]*)/' => TypeKind::EnumType,
        ];

        $types = [];
        foreach ($patterns as $pattern => $kind) {
            if (preg_match_all($pattern, $source->masked, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $start = $source->lineAt($match[0][1]);
                $brace = strpos($source->masked, '{', $match[0][1]);
                $end = $brace === false || $kind === TypeKind::TypeAlias ? null : $source->matching($brace);

                $types[] = new TypeDefinition(
                    $match[1][0],
                    $match[1][0],
                    $kind,
                    startLine: $start,
                    endLine: $end === null ? $start : max($start, $source->lineAt($end)),
                );
            }
        }

        return $types;
    }

    /**
     * @param list<array{0: int, 1: int}> $classRanges
     * @return list<FunctionInfo>
     */
    private function functions(ScannedSource $source, array $classRanges, bool $isJsx): array
    {
        $functions = [];
        $exportedNames = $this->exportedNames($source);

        foreach ([self::FUNCTION_PATTERN, self::ARROW_PATTERN] as $pattern) {
            if (preg_match_all($pattern, $source->masked, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $offset = $match[0][1];
                if ($this->insideAny($offset, $classRanges)) {
                    continue;
                }

                $function = $pattern === self::FUNCTION_PATTERN
                    ? $this->declaredFunction($source, $match, $isJsx, $exportedNames)
                    : $this->arrowFunction($source, $match, $isJsx, $exportedNames);

                if ($function !== null) {
                    $functions[$function->startLine . ':' . $function->name] = $function;
                }
            }
        }

        ksort($functions, SORT_NATURAL);

        return $this->withoutNested(array_values($functions));
    }

    /**
     * @param array<int, array{0: string, 1: int}> $match
     * @param array<string, true> $exportedNames
     */
    private function declaredFunction(
        ScannedSource $source,
        array $match,
        bool $isJsx,
        array $exportedNames,
    ): ?FunctionInfo {
        $name = $match[3][0];
        $open = $match[0][1] + strlen($match[0][0]) - 1;
        $close = $source->matching($open);
        if ($close === null) {
            return null;
        }

        [$returnType, $blockStart] = $this->signatureTail($source, $close);
        $end = $blockStart === null ? $close : ($source->matching($blockStart) ?? $close);
        $exported = ($match[1][1] ?? -1) >= 0 && $match[1][0] !== '' || isset($exportedNames[$name]);

        return $this->functionInfo($source, $name, $match[0][1], $open, $close, $end, $returnType, $exported, $isJsx);
    }

    /**
     * @param array<int, array{0: string, 1: int}> $match
     * @param array<string, true> $exportedNames
     */
    private function arrowFunction(
        ScannedSource $source,
        array $match,
        bool $isJsx,
        array $exportedNames,
    ): ?FunctionInfo {
        $name = $match[2][0];
        $matchEnd = $match[0][1] + strlen($match[0][0]);
        $isSingleParameter = isset($match[4]) && $match[4][1] >= 0 && $match[4][0] !== '';
        $isFunctionKeyword = isset($match[3]) && $match[3][1] >= 0 && $match[3][0] !== '';
        $returnType = null;

        if ($isSingleParameter) {
            $open = $match[4][1];
            $close = $open + strlen($match[4][0]) - 1;
            $arrow = $matchEnd - 1;
        } else {
            $open = $matchEnd - 1;
            $close = $source->matching($open);
            if ($close === null) {
                return null;
            }

            if ($isFunctionKeyword) {
                [$returnType, $blockStart] = $this->signatureTail($source, $close);
                $end = $blockStart === null ? $close : ($source->matching($blockStart) ?? $close);

                return $this->functionInfo(
                    $source,
                    $name,
                    $match[0][1],
                    $open,
                    $close,
                    $end,
                    $returnType,
                    $this->isExported($match, $name, $exportedNames),
                    $isJsx,
                );
            }

            $tail = substr($source->masked, $close + 1, 200);
            if (preg_match('/^\s*(?::\s*([^=]+?))?\s*=>/', $tail, $arrowMatch) !== 1) {
                return null;
            }
            $arrow = $close + strlen($arrowMatch[0]);
            $returnType = isset($arrowMatch[1]) && trim($arrowMatch[1]) !== '' ? trim($arrowMatch[1]) : null;
        }

        $end = $this->expressionEnd($source, $arrow + 1);

        return $this->functionInfo(
            $source,
            $name,
            $match[0][1],
            $open,
            $close,
            $end,
            $returnType,
            $this->isExported($match, $name, $exportedNames),
            $isJsx,
            $isSingleParameter ? [$match[4][0]] : null,
        );
    }

    /**
     * @param list<string>|null $parameters
     */
    private function functionInfo(
        ScannedSource $source,
        string $name,
        int $declaration,
        int $open,
        int $close,
        int $end,
        ?string $returnType,
        bool $exported,
        bool $isJsx,
        ?array $parameters = null,
    ): FunctionInfo {
        $body = substr($source->masked, $close, max(0, $end - $close + 1));
        $originalBody = substr($source->original, $close, max(0, $end - $close + 1));
        $start = $source->lineAt($declaration);
        $isPascal = preg_match('/^[A-Z]/', $name) === 1;
        $hasJsx = preg_match('/<\/?[A-Za-z][\w.]*[\s>\/]/', $originalBody) === 1
            && preg_match('/\/>|<\//', $originalBody) === 1;

        return new FunctionInfo(
            $name,
            $parameters ?? $this->parameters(substr($source->original, $open + 1, max(0, $close - $open - 1))),
            $returnType,
            $start,
            max($start, $source->lineAt($end)),
            $this->complexity($body),
            $exported,
            $isPascal && ($isJsx || $hasJsx),
            preg_match('/^use[A-Z0-9]/', $name) === 1,
        );
    }

    /**
     * Tipo de retorno opcional y offset de la llave que abre el cuerpo tras ")".
     *
     * @return array{0: ?string, 1: ?int}
     */
    private function signatureTail(ScannedSource $source, int $close): array
    {
        $length = strlen($source->masked);
        $returnType = null;

        for ($i = $close + 1; $i < $length; $i++) {
            $char = $source->masked[$i];
            if ($char === '{') {
                $tail = trim(substr($source->masked, $close + 1, $i - $close - 1));
                if (str_starts_with($tail, ':')) {
                    $returnType = trim(substr($tail, 1));
                }

                return [$returnType === '' ? null : $returnType, $i];
            }

            if ($char === ';' || ($char === '=' && ($source->masked[$i + 1] ?? '') === '>')) {
                return [null, null];
            }
        }

        return [null, null];
    }

    private function expressionEnd(ScannedSource $source, int $start): int
    {
        $length = strlen($source->masked);
        $i = $start;
        while ($i < $length && ctype_space($source->masked[$i])) {
            $i++;
        }

        $char = $source->masked[$i] ?? '';
        if ($char === '{' || $char === '(') {
            return $source->matching($i) ?? $length - 1;
        }

        $newline = strpos($source->masked, "\n", $i);

        return $newline === false ? $length - 1 : $newline;
    }

    /**
     * @return list<ApiCall>
     */
    private function apiCalls(ScannedSource $source): array
    {
        $calls = [];

        if (preg_match_all('/\bfetch\s*\(/', $source->masked, $fetches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($fetches[0] as [$text, $offset]) {
                $open = $offset + strlen($text) - 1;
                $url = $source->stringAt($open + 1);
                if ($url === null || !$this->looksLikeEndpoint($url)) {
                    continue;
                }

                $close = $source->matching($open) ?? $open;
                $arguments = substr($source->original, $open, $close - $open + 1);
                $method = preg_match('/\bmethod\s*:\s*[\'"`](\w+)/i', $arguments, $m) === 1 ? $m[1] : 'GET';

                $calls[] = new ApiCall($method, $url, $source->lineAt($offset));
            }
        }

        if (
            preg_match_all(
                self::HTTP_METHOD_PATTERN,
                $source->masked,
                $requests,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
            ) > 0
        ) {
            foreach ($requests as $request) {
                $open = $request[0][1] + strlen($request[0][0]) - 1;
                $url = $source->stringAt($open + 1);
                if ($url !== null && $this->looksLikeEndpoint($url)) {
                    $calls[] = new ApiCall($request[1][0], $url, $source->lineAt($request[0][1]));
                }
            }
        }

        usort($calls, static fn (ApiCall $a, ApiCall $b): int => $a->line <=> $b->line);

        return $calls;
    }

    /**
     * @return array{0: list<DataAccess>, 1: list<string>, 2: list<string>}
     */
    private function sqlStrings(ScannedSource $source): array
    {
        $accesses = [];
        $tables = [];
        $texts = [];

        foreach ($source->strings as [$content, $offset]) {
            if (!$this->sql->isStatement($content)) {
                continue;
            }

            $found = $this->sql->referencedTables($content);
            $tables = [...$tables, ...$found];
            $texts[] = $content;
            $accesses[] = new DataAccess(
                DataAccessKind::RawSql,
                $source->lineAt($offset),
                $this->sql->snippet($content),
                $found,
            );
        }

        $tables = array_values(array_unique($tables));
        sort($tables);

        return [$accesses, $tables, $texts];
    }

    /**
     * @return array<string, true>
     */
    private function exportedNames(ScannedSource $source): array
    {
        $names = [];

        if (preg_match_all('/\bexport\s+default\s+([A-Za-z_$][\w$]*)\s*;?\s*$/m', $source->masked, $defaults) > 0) {
            foreach ($defaults[1] as $name) {
                $names[$name] = true;
            }
        }

        if (preg_match_all('/\bexport\s*\{([^}]*)\}/', $source->masked, $lists) > 0) {
            foreach ($lists[1] as $list) {
                foreach (explode(',', $list) as $item) {
                    $name = trim(explode(' as ', trim($item))[0]);
                    if ($name !== '') {
                        $names[$name] = true;
                    }
                }
            }
        }

        return $names;
    }

    /**
     * @param array<int, array{0: string, 1: int}> $match
     * @param array<string, true> $exportedNames
     */
    private function isExported(array $match, string $name, array $exportedNames): bool
    {
        return (($match[1][1] ?? -1) >= 0 && $match[1][0] !== '') || isset($exportedNames[$name]);
    }

    /**
     * Descarta funciones declaradas dentro de otras (handlers internos de un componente, por ejemplo).
     *
     * @param list<FunctionInfo> $functions
     * @return list<FunctionInfo>
     */
    private function withoutNested(array $functions): array
    {
        return array_values(array_filter(
            $functions,
            static function (FunctionInfo $candidate) use ($functions): bool {
                foreach ($functions as $outer) {
                    $contains = $outer !== $candidate
                        && $outer->startLine <= $candidate->startLine
                        && $outer->endLine >= $candidate->endLine
                        && ($outer->startLine < $candidate->startLine || $outer->endLine > $candidate->endLine);

                    if ($contains) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    /**
     * @return list<string>
     */
    private function parameters(string $text): array
    {
        $parameters = [];
        $depth = 0;
        $current = '';
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if (in_array($char, ['(', '{', '[', '<'], true)) {
                $depth++;
            } elseif (in_array($char, [')', '}', ']', '>'], true)) {
                $depth = max(0, $depth - 1);
            }

            if ($char === ',' && $depth === 0) {
                $parameters[] = $current;
                $current = '';
                continue;
            }

            $current .= $char;
        }
        $parameters[] = $current;

        $clean = [];
        foreach ($parameters as $parameter) {
            $parameter = trim(preg_replace('/\s+/', ' ', $parameter) ?? $parameter);
            if ($parameter !== '') {
                $clean[] = mb_strlen($parameter) > 40 ? mb_substr($parameter, 0, 39) . '…' : $parameter;
            }
        }

        return $clean;
    }

    private function complexity(string $code): int
    {
        $pattern = '/\b(?:if|for|while|case|catch)\b|&&|\|\||\?\?(?!=)|(?<![?.])\?(?![.?:=])/';

        return 1 + (preg_match_all($pattern, $code) ?: 0);
    }

    private function depth(string $text): int
    {
        return substr_count($text, '{') - substr_count($text, '}');
    }

    /**
     * @param list<array{0: int, 1: int}> $ranges
     */
    private function insideAny(int $offset, array $ranges): bool
    {
        foreach ($ranges as [$start, $end]) {
            if ($offset > $start && $offset < $end) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeEndpoint(string $url): bool
    {
        return str_starts_with($url, '/') || preg_match('#^https?://#i', $url) === 1 || str_contains($url, '/api');
    }
}
