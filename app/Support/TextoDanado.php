<?php

namespace App\Support;

/**
 * Textos en UTF-8 que algún programa leyó con otra codificación: "limón" quedó como "limÃ³n".
 *
 * Cada letra dañada son dos o tres símbolos con un único significado posible, así que se puede revertir sin adivinar,
 * aunque se haya dañado varias veces o solo una parte del texto. Lo que ya se perdió ("lim?n") no se inventa.
 */
final class TextoDanado
{
    /** Símbolos de Windows-1252 para los bytes 0x80 a 0x9F; los que faltan no tienen símbolo. */
    private const WINDOWS = [
        '€' => 0x80, '‚' => 0x82, 'ƒ' => 0x83, '„' => 0x84, '…' => 0x85, '†' => 0x86, '‡' => 0x87, 'ˆ' => 0x88, '‰' => 0x89,
        'Š' => 0x8A, '‹' => 0x8B, 'Œ' => 0x8C, 'Ž' => 0x8E, '‘' => 0x91, '’' => 0x92, '“' => 0x93, '”' => 0x94, '•' => 0x95,
        '–' => 0x96, '—' => 0x97, '˜' => 0x98, '™' => 0x99, 'š' => 0x9A, '›' => 0x9B, 'œ' => 0x9C, 'ž' => 0x9E, 'Ÿ' => 0x9F,
    ];

    /** Lo mismo al abrir un CSV con Excel en Mac. */
    private const MAC = [
        '√°' => 'á', '√©' => 'é', '√≠' => 'í', '√≥' => 'ó', '√∫' => 'ú', '√±' => 'ñ', '√º' => 'ü', '√Å' => 'Á', '√â' => 'É',
        '√ç' => 'Í', '√ì' => 'Ó', '√ö' => 'Ú', '√ë' => 'Ñ', '√ú' => 'Ü', '¬°' => '¡', '¬ø' => '¿', '¬∞' => '°', '¬∫' => 'º',
        '¬™' => 'ª', '¬Æ' => '®',
    ];

    private const VECES = 4;

    public static function reparar(string $texto): string
    {
        $reparado = strtr($texto, self::MAC);
        // Solo lo que puede seguir a la primera letra dañada, para no juntar dos que son independientes.
        $resto = '[\x{80}-\x{BF}'.implode('', array_keys(self::WINDOWS)).']';

        for ($vez = 0; $vez < self::VECES; $vez++) {
            $anterior = $reparado;
            $reparado = preg_replace_callback(
                "/[ÂÃÅÆË]{$resto}|â{$resto}{2}/u",
                fn (array $partes): string => self::letra($partes[0]) ?? $partes[0],
                $anterior,
            ) ?? $anterior;

            if ($reparado === $anterior) {
                break;
            }
        }

        // El espacio "duro" que queda de un "Â " no se distingue de uno normal.
        return $reparado === $texto ? $texto : str_replace("\u{A0}", ' ', $reparado);
    }

    /** Le quedan letras perdidas o símbolos que no se pueden deducir: alguien debe escribirlo. */
    public static function tienePerdidas(string $texto): bool
    {
        $sinEnlaces = preg_replace('/\S+(:\/\/|www\.)\S+/u', '', $texto) ?? $texto;

        return preg_match('/\x{FFFD}|[\x{80}-\x{9F}]|[ÂÃ]|â€|√|\p{L}\?\p{L}/u', $sinEnlaces) === 1;
    }

    /** La letra que forman esos símbolos, o null si no forman ninguna que se use en español. */
    private static function letra(string $simbolos): ?string
    {
        $bytes = '';

        foreach (mb_str_split($simbolos) as $simbolo) {
            $byte = self::WINDOWS[$simbolo] ?? mb_ord($simbolo);

            if ($byte > 0xFF) {
                return null;
            }

            $bytes .= chr($byte);
        }

        if (! mb_check_encoding($bytes, 'UTF-8') || mb_strlen($bytes) !== 1) {
            return null;
        }

        return mb_ord($bytes) <= 0xFF || isset(self::WINDOWS[$bytes]) ? $bytes : null;
    }
}
