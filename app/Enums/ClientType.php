<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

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
}
