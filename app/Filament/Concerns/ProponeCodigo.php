<?php

namespace App\Filament\Concerns;

/** Para las páginas de creación que usan CampoCodigo: recuerda el código propuesto. */
trait ProponeCodigo
{
    /** Último código que propuso el formulario: mientras siga puesto, se actualiza con el nombre y el tipo. */
    public ?string $codigoPropuesto = null;
}
