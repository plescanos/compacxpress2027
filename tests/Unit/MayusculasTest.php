<?php

namespace Tests\Unit;

use App\Support\Mayusculas;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MayusculasTest extends TestCase
{
    #[DataProvider('nombres')]
    public function test_uppercases_everything_but_units(string $nombre, string $esperado): void
    {
        $this->assertSame($esperado, Mayusculas::texto($nombre));
        $this->assertSame($esperado, Mayusculas::texto($esperado));
    }

    /** @return list<array{0: string, 1: string}> */
    public static function nombres(): array
    {
        return [
            ['Jabón líquido de piña 500 ml', 'JABÓN LÍQUIDO DE PIÑA 500 ml'],
            ['Detergente 20Kg. industrial', 'DETERGENTE 20Kg. INDUSTRIAL'],
            ['Lavavajillas limón kg.', 'LAVAVAJILLAS LIMÓN kg.'],
            ['Cloro 400gr x 12 un', 'CLORO 400gr X 12 UN'],
            ['Cera 5 l y gel 90 g', 'CERA 5 l Y GEL 90 g'],
            ['Grasa, kilogramo y galón', 'GRASA, KILOGRAMO Y GALÓN'],
            ['limÃ³n dañado', 'limÃ³n dañado'],
        ];
    }
}
