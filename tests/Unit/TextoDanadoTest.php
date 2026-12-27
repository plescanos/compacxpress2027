<?php

namespace Tests\Unit;

use App\Support\TextoDanado;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextoDanadoTest extends TestCase
{
    /** Lo que hace un programa que lee como Windows-1252 un texto en UTF-8. */
    private static function danar(string $texto): string
    {
        return implode('', array_map(
            fn (string $byte): string => in_array(ord($byte), [0x81, 0x8D, 0x8F, 0x90, 0x9D], true) ? mb_chr(ord($byte)) : mb_convert_encoding($byte, 'UTF-8', 'Windows-1252'),
            str_split($texto),
        ));
    }

    public function test_reverts_every_spanish_letter_even_if_damaged_several_times(): void
    {
        $correcto = 'ÁÉÍÓÚÑÜ áéíóúñü ¿¡ °ºª® “limón” – 5’ …';
        $texto = $correcto;

        for ($vez = 1; $vez <= 3; $vez++) {
            $texto = self::danar($texto);
            $this->assertSame($correcto, TextoDanado::reparar($texto), "Dañado {$vez} veces");
        }
    }

    #[DataProvider('textos')]
    public function test_repairs_only_what_is_damaged(string $texto, string $esperado, bool $perdidas = false): void
    {
        $this->assertSame($esperado, TextoDanado::reparar($texto));
        $this->assertSame($perdidas, TextoDanado::tienePerdidas($esperado));
    }

    /** @return array<string, array{0: string, 1: string, 2?: bool}> */
    public static function textos(): array
    {
        return [
            'el de la captura' => ['Lavavajillas Antigrasa Ultrabrillo limÃ³n kg.', 'Lavavajillas Antigrasa Ultrabrillo limón kg.'],
            'solo una parte dañada' => ['JabÃ³n y limón', 'Jabón y limón'],
            'abierto en Excel de Mac' => ['jab√≥n', 'jabón'],
            'correcto' => ['CAFÉ® Niño PINGÜINO ¿Qué tal? 50% – 1 °C', 'CAFÉ® Niño PINGÜINO ¿Qué tal? 50% – 1 °C'],
            'enlace' => ['Vea https://compac.ec/x?y=1', 'Vea https://compac.ec/x?y=1'],
            'perdida' => ['JABÃN', 'JABÃN', true],
            'perdida con ?' => ['lim?n', 'lim?n', true],
            'perdida y otra que no' => ["LimÃ³n l\u{FFFD}quido", "Limón l\u{FFFD}quido", true],
        ];
    }
}
