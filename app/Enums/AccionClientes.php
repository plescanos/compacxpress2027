<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Qué se hizo con la base de clientes, guardado como palabra en `registros_clientes.accion`. */
enum AccionClientes: string implements HasColor, HasLabel
{
    case Respaldo = 'respaldo';
    case Actualizacion = 'actualizacion';

    public function getLabel(): string
    {
        return match ($this) {
            self::Respaldo => 'Descargó un respaldo',
            self::Actualizacion => 'Actualizó clientes',
        };
    }

    public function getColor(): string
    {
        return $this === self::Respaldo ? 'info' : 'warning';
    }
}
