<?php

namespace App\Support;

use App\Models\Cliente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Código de cliente: letras, guion y número, p. ej. CLIM-001.
 *
 * Los códigos importados se conservan como venían (en mayúsculas), aunque no traigan guion,
 * pero cuentan como repetidos: "CLIM001" y "CLIM-001" son el mismo código.
 */
final class CodigoCliente
{
    /** Mayúsculas y sin espacios de más. */
    public static function normalizar(?string $codigo): ?string
    {
        $limpio = Str::upper(Str::squish((string) $codigo));

        return $limpio === '' ? null : $limpio;
    }

    /** Además pone el guion si falta entre las letras y el número: "clim 001" → "CLIM-001". */
    public static function formatear(?string $codigo): ?string
    {
        $codigo = self::normalizar($codigo);

        return $codigo === null ? null : preg_replace('/^(\p{L}+)[\s-]*(\d+)$/u', '$1-$2', $codigo);
    }

    public static function esValido(?string $codigo): bool
    {
        return preg_match('/^\p{L}+-\d+$/u', (string) $codigo) === 1;
    }

    /** Otro cliente que ya usa el código, con o sin guion. */
    public static function duenio(?string $codigo, ?Cliente $excepto = null): ?Cliente
    {
        $codigo = self::normalizar($codigo);

        return $codigo === null ? null : Cliente::query()
            ->whereRaw("replace(replace(upper(codigo), '-', ''), ' ', '') = ?", [str_replace(['-', ' '], '', $codigo)])
            ->when($excepto, fn (Builder $query): Builder => $query->whereKeyNot($excepto->getKey()))
            ->first();
    }

    /**
     * Siguiente código libre de la misma serie: CLIM-001 → CLIM-002, o CLIM → CLIM-001.
     * Es null si el texto no empieza por letras o no se entiende como código.
     */
    public static function siguienteLibre(?string $codigo): ?string
    {
        if (! preg_match('/^(\p{L}+)-?(\d{1,9})?$/u', (string) self::formatear($codigo), $partes)) {
            return null;
        }

        $letras = $partes[1];
        $digitos = $partes[2] ?? '000';
        $usados = Cliente::query()
            ->whereLike('codigo', $letras.'%')
            ->pluck('codigo')
            ->mapWithKeys(fn (string $usado): array => [self::formatear($usado) => true]);

        $numero = (int) $digitos;

        do {
            $sugerido = $letras.'-'.str_pad((string) ++$numero, strlen($digitos), '0', STR_PAD_LEFT);
        } while ($usados->has($sugerido));

        return $sugerido;
    }
}
