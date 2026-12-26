<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

/**
 * Tipo de cliente, guardado como palabra en `users.tipo_cliente`.
 * Los mismos 8 tipos de la tabla `tipo_cliente` del sistema antiguo.
 */
enum ClientType: string implements HasLabel
{
    case Hotelero = 'hotelero';
    case Mayorista = 'mayorista';
    case Franquiciado = 'franquiciado';
    case Distribuidor = 'distribuidor';
    case Industrial = 'industrial';
    case Comercial = 'comercial';
    case Corporativo = 'corporativo';
    case Interno = 'interno';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    /** Letras propias de los tipos que no usan las dos primeras de su nombre. "CL" es también el prefijo sin tipo. */
    private const PREFIJOS_PROPIOS = [
        'comercial' => 'CL',
        'interno' => 'CI',
    ];

    /**
     * Letras con que empieza el código de cliente (FR en FRIM-001): las dos primeras del tipo. Un tipo nuevo
     * recibe las suyas solo; si ya las usa otro, toma la primera y la siguiente que quede libre.
     */
    public function prefijoCodigo(): string
    {
        $prefijos = self::PREFIJOS_PROPIOS;

        foreach (self::cases() as $tipo) {
            $prefijos[$tipo->value] ??= self::prefijoLibre($tipo->value, $prefijos);
        }

        return $prefijos[$this->value];
    }

    /** @param  array<string, string>  $usados */
    private static function prefijoLibre(string $tipo, array $usados): string
    {
        $letras = strtoupper(Str::slug($tipo, ''));

        foreach (str_split(substr($letras, 1)) as $letra) {
            if (! in_array($letras[0].$letra, $usados, true)) {
                return $letras[0].$letra;
            }
        }

        return $letras;
    }
}
