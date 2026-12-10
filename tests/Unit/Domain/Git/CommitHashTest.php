<?php

declare(strict_types=1);

use App\Domain\Git\CommitHash;
use App\Domain\Shared\InvalidValueException;

describe('CommitHash', function (): void {
    it('normaliza a minúsculas y abrevia', function (): void {
        $hash = CommitHash::fromString('  ABCDEF1234567890ABCDEF1234567890ABCDEF12 ');

        expect($hash->value())->toBe('abcdef1234567890abcdef1234567890abcdef12')
            ->and($hash->short())->toBe('abcdef1')
            ->and($hash->short(10))->toBe('abcdef1234')
            ->and((string) $hash)->toBe($hash->value());
    });

    it('acepta SHA-1, SHA-256 y abreviaturas', function (string $hash): void {
        expect(CommitHash::fromString($hash)->value())->toBe(strtolower($hash));
    })->with([
        'abreviado' => ['a1b2c3d'],
        'sha1' => [str_repeat('f', 40)],
        'sha256' => [str_repeat('0', 64)],
    ]);

    it('rechaza valores que no son hashes', function (string $hash): void {
        CommitHash::fromString($hash);
    })->with(['', 'abc', 'xyz12345', str_repeat('a', 65), 'abc 123'])->throws(InvalidValueException::class);

    it('compara por valor y por prefijo', function (): void {
        $hash = CommitHash::fromString(str_repeat('ab', 20));

        expect($hash->equals(CommitHash::fromString(str_repeat('AB', 20))))->toBeTrue()
            ->and($hash->matches('abab'))->toBeTrue()
            ->and($hash->matches('abc'))->toBeFalse()
            ->and($hash->matches('baba'))->toBeFalse();
    });

    it('no permite abreviaturas demasiado cortas', function (): void {
        CommitHash::fromString('abcdef1')->short(3);
    })->throws(InvalidValueException::class);
});
