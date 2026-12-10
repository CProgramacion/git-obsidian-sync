<?php

declare(strict_types=1);

use App\Domain\Debt\TestIndex;

describe('TestIndex', function (): void {
    it('reconoce rutas de test de PHP y JavaScript', function (string $path, bool $isTest): void {
        expect(TestIndex::isTestPath($path))->toBe($isTest);
    })->with([
        ['tests/Unit/RespelTest.php', true],
        ['app/Modules/Respel/Tests/X.php', true],
        ['src/features/respel/RespelList.test.tsx', true],
        ['src/__tests__/api.ts', true],
        ['web/app.spec.js', true],
        ['app/Http/Controllers/TestimonialController.php', false],
        ['src/latest/Contest.ts', false],
    ]);

    it('sabe qué símbolos están cubiertos por nombre de archivo o por mención', function (): void {
        $index = TestIndex::fromFiles([
            'tests/Unit/RegistrarResiduoUseCaseTest.php' => '<?php it("x", fn () => true);',
            'tests/Feature/ApiTest.php' => '<?php use App\Http\RespelController; new RespelController();',
            'src/features/RespelList.test.tsx' => 'render(<RespelList />)',
        ]);

        expect($index->covers('RegistrarResiduoUseCase'))->toBeTrue()
            ->and($index->covers('RespelController'))->toBeTrue()
            ->and($index->covers('RespelList'))->toBeTrue()
            ->and($index->covers('PdoResiduoRepository'))->toBeFalse()
            ->and($index->count())->toBe(3)
            ->and((new TestIndex())->covers('X'))->toBeFalse();
    });
});
