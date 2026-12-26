<?php

namespace App\Support;

use App\Enums\ClientType;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Código de clientes (CLFRJP-001) y del personal (COAT-001): letras, guion y número.
 * No se repite entre unos y otros, aunque se guarden en tablas distintas.
 *
 * Los códigos importados se conservan como venían (en mayúsculas), aunque no traigan guion,
 * pero cuentan como repetidos: "CLIM001" y "CLIM-001" son el mismo código.
 */
final class Codigo
{
    private const PREFIJO_CLIENTE = 'CL';

    /** Igual para administradores: serlo es un permiso que puede cambiar, y el código no. */
    private const PREFIJO_COLABORADOR = 'CO';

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

    /** Nombre del cliente o colaborador que ya usa el código, con o sin guion. */
    public static function duenio(?string $codigo, Cliente|User|null $excepto = null): ?string
    {
        $codigo = self::normalizar($codigo);

        if ($codigo === null) {
            return null;
        }

        $buscar = fn (string $modelo): Cliente|User|null => $modelo::query()
            ->whereRaw("replace(replace(upper(codigo), '-', ''), ' ', '') = ?", [str_replace(['-', ' '], '', $codigo)])
            ->when($excepto instanceof $modelo, fn (Builder $query): Builder => $query->whereKeyNot($excepto->getKey()))
            ->first();

        return $buscar(Cliente::class)?->nombre() ?? $buscar(User::class)?->name;
    }

    /**
     * Código propuesto para un cliente nuevo: CL, letras del tipo, iniciales del nombre y el número que sigue.
     * Juan Pérez, franquiciado → CLFRJP-001; Hotel Casa Real, hotelero → CLHOCR-001. Sin tipo todavía, CLJP-001. Es null mientras no haya nombre.
     */
    public static function paraCliente(?string $nombre, ?ClientType $tipo): ?string
    {
        $iniciales = self::iniciales($nombre, $tipo);

        return $iniciales === null ? null : self::siguiente(self::PREFIJO_CLIENTE.$tipo?->prefijoCodigo().$iniciales);
    }

    /** Código propuesto para alguien de la empresa: Ana Torres → COAT-001. */
    public static function paraColaborador(?string $nombre): ?string
    {
        $iniciales = self::iniciales($nombre);

        return $iniciales === null ? null : self::siguiente(self::PREFIJO_COLABORADOR.$iniciales);
    }

    /**
     * Código que sigue al último de la misma serie: CLIM-001 → CLIM-002, o CLIM → CLIM-001 si no hay ninguno.
     * Es null si el texto no empieza por letras o no se entiende como código.
     */
    public static function siguiente(?string $codigo): ?string
    {
        if (! preg_match('/^(\p{L}+)-?(\d{1,9})?$/u', (string) self::formatear($codigo), $partes)) {
            return null;
        }

        $letras = $partes[1];
        $ultimo = collect([Cliente::class, User::class])
            ->flatMap(fn (string $modelo) => $modelo::query()->whereLike('codigo', $letras.'%')->pluck('codigo'))
            ->map(fn (string $usado): int => preg_match('/^'.$letras.'-(\d{1,9})$/u', (string) self::formatear($usado), $numero) ? (int) $numero[1] : 0)
            ->max() ?? 0;

        return $letras.'-'.str_pad((string) ($ultimo + 1), strlen($partes[2] ?? '000'), '0', STR_PAD_LEFT);
    }

    /**
     * Iniciales de las dos primeras palabras; con una sola, sus dos primeras letras. No cuentan "de", "la", "y"...
     * ni la palabra que repite el tipo ("Hotel" en un hotelero), que ya está en las letras del tipo.
     */
    private static function iniciales(?string $nombre, ?ClientType $tipo = null): ?string
    {
        $palabras = Str::of(Str::ascii((string) $nombre))
            ->lower()
            ->matchAll('/[a-z]+/')
            ->reject(fn (string $palabra): bool => in_array($palabra, ['de', 'del', 'el', 'la', 'las', 'los', 'y', 'e'], true))
            ->values();

        $sinTipo = $palabras
            ->reject(fn (string $palabra): bool => $tipo !== null && strlen($palabra) >= 5 && str_starts_with($tipo->value, substr($palabra, 0, 5)))
            ->values();
        $palabras = $sinTipo->isEmpty() ? $palabras : $sinTipo;

        return match ($palabras->count()) {
            0 => null,
            1 => Str::upper(substr($palabras[0], 0, 2)),
            default => Str::upper($palabras[0][0].$palabras[1][0]),
        };
    }
}
