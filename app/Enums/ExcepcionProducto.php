<?php

namespace App\Enums;

/** Lo que cambia un cliente respecto de su lista de productos. Guardado como palabra en `cliente_sku.excepcion`. */
enum ExcepcionProducto: string
{
    /** Lo tiene aunque no esté en su lista. */
    case Agregado = 'agregado';

    /** No lo tiene aunque esté en su lista. */
    case Quitado = 'quitado';
}
