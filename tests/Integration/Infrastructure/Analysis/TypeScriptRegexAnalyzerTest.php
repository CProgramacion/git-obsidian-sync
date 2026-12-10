<?php

declare(strict_types=1);

use App\Domain\Code\Language;
use App\Domain\Code\MarkerType;
use App\Domain\Code\TypeKind;
use App\Domain\Code\Visibility;
use App\Infrastructure\Analysis\TypeScriptRegexAnalyzer;

describe('TypeScriptRegexAnalyzer', function (): void {
    it('extrae componentes, hooks, funciones, tipos, imports y llamadas HTTP', function (): void {
        $code = <<<'TSX'
            import React, { useEffect, useState } from 'react';
            import axios from "axios";
            import type { Residuo } from './tipos';
            // FIXME: manejar errores de red
            /* TODO: paginar */
            export interface RespelProps { sedeId: number }
            export type Filtro = { texto: string };
            enum Estado { Activo, Inactivo }

            export default function RespelList({ sedeId }: RespelProps) {
                const [items, setItems] = useState<Residuo[]>([]);
                const guardar = async () => axios.post('/api/respel/' + sedeId, {});
                useEffect(() => {
                    fetch(`/api/respel?sede=${sedeId}`).then((r) => r.json()).then(setItems);
                }, [sedeId]);
                return items.length > 0 ? <ul>{items.map((i) => <li key={i.id}>{i.tipo}</li>)}</ul> : <p>Vacío</p>;
            }

            export const useResiduos = (sedeId: number) => {
                if (!sedeId) {
                    return null;
                }
                return fetch('/api/respel/' + sedeId, { method: 'DELETE' });
            };

            const Tarjeta = React.memo(({ titulo }: { titulo: string }) => <div>{titulo}</div>);

            function formatear(valor: number): string {
                return valor > 10 ? 'alto' : 'bajo';
            }

            const texto = "fetch('/no/es/llamada') // TODO: tampoco marcador";
            const mapa = new Map(); mapa.get('clave');
            TSX;

        $file = (new TypeScriptRegexAnalyzer())->analyze('src/features/respel/RespelList.tsx', $code);
        $functions = [];
        foreach ($file->functions as $function) {
            $functions[$function->name] = $function;
        }

        expect($file->language)->toBe(Language::TypeScript)
            ->and($file->imports)->toBe(['react', 'axios', './tipos'])
            ->and(array_map(static fn ($t): string => $t->kind->value . ':' . $t->name, $file->types))
            ->toBe(['interfaz:RespelProps', 'tipo:Filtro', 'enum:Estado'])
            ->and(array_keys($functions))->toBe(['RespelList', 'useResiduos', 'Tarjeta', 'formatear'])
            ->and($functions['RespelList']->component)->toBeTrue()
            ->and($functions['RespelList']->exported)->toBeTrue()
            ->and($functions['RespelList']->startLine)->toBe(10)
            ->and($functions['RespelList']->endLine)->toBe(17)
            ->and($functions['useResiduos']->hook)->toBeTrue()
            ->and($functions['useResiduos']->complexity)->toBe(2)
            ->and($functions['Tarjeta']->component)->toBeTrue()
            ->and($functions['formatear']->returnType)->toBe('string')
            ->and($functions['formatear']->complexity)->toBe(2)
            ->and($functions['formatear']->component)->toBeFalse()
            ->and(array_map(static fn ($c): string => $c->label() . '@' . $c->line, $file->apiCalls))->toBe([
                'POST /api/respel@12',
                'GET /api/respel@14',
                'DELETE /api/respel@23',
            ])
            ->and(array_map(static fn ($m): string => $m->type->value . '@' . $m->line, $file->markers))
            ->toBe(['FIXME@4', 'TODO@5'])
            ->and($file->markers[0]->type)->toBe(MarkerType::Fixme);
    });

    it('extrae clases con herencia, interfaces, métodos y dependencias del constructor', function (): void {
        $code = <<<'TS'
            export class PagoService extends BaseService implements Pagable, Auditable {
                private readonly cache = new Map<string, number>();

                constructor(private readonly repo: PagoRepository, private http: HttpClient) {
                    super();
                }

                public async pagar(monto: number): Promise<void> {
                    if (monto > 0 && this.cache.size) {
                        await this.repo.guardar(monto);
                    }
                }

                private static calcular(): number {
                    return 1;
                }
            }
            TS;

        $type = (new TypeScriptRegexAnalyzer())->analyze('src/services/pago.service.ts', $code)->types[0];

        expect($type->name)->toBe('PagoService')
            ->and($type->kind)->toBe(TypeKind::ClassType)
            ->and($type->extends)->toBe('BaseService')
            ->and($type->implements)->toBe(['Pagable', 'Auditable'])
            ->and($type->dependencies)->toBe(['PagoRepository', 'HttpClient'])
            ->and(array_map(static fn ($m): string => $m->visibility->value . ' ' . $m->name, $type->methods))
            ->toBe(['public constructor', 'public pagar', 'private calcular'])
            ->and($type->method('pagar')?->complexity)->toBe(3)
            ->and($type->method('calcular')?->isStatic)->toBeTrue()
            ->and($type->method('pagar')?->visibility)->toBe(Visibility::Public)
            ->and($type->startLine)->toBe(1)
            ->and($type->endLine)->toBe(17);
    });

    it('detecta SQL en cadenas de un backend Node', function (): void {
        $file = (new TypeScriptRegexAnalyzer())->analyze(
            'server/db.js',
            "const q = 'SELECT * FROM pagos WHERE id = $1 RETURNING id';\n",
        );

        expect($file->language)->toBe(Language::JavaScript)
            ->and($file->tablesReferenced)->toBe(['pagos'])
            ->and($file->dialectHints)->toBe(['postgresql'])
            ->and($file->dataAccesses)->toHaveCount(1);
    });

    it('solo admite archivos de script reales', function (string $path, bool $supported): void {
        expect((new TypeScriptRegexAnalyzer())->supports($path))->toBe($supported);
    })->with([
        ['a.ts', true], ['a.tsx', true], ['a.jsx', true], ['a.mjs', true],
        ['tipos.d.ts', false], ['vendor.min.js', false], ['a.php', false],
    ]);
});
