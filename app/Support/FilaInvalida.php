<?php

namespace App\Support;

use RuntimeException;

/** Una fila de ImportadorSkus que no se puede guardar; el mensaje dice qué corregir en el archivo. */
final class FilaInvalida extends RuntimeException
{
    /** @param  bool  $porCodigo  se arregla con otro código: se puede corregir en la pantalla, sin cambiar el archivo */
    public function __construct(string $mensaje, public readonly bool $porCodigo = false)
    {
        parent::__construct($mensaje);
    }
}
