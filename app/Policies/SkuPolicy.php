<?php

namespace App\Policies;

use App\Models\Sku;
use App\Models\User;

class SkuPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('productos.ver');
    }

    public function view(User $user, Sku $sku): bool
    {
        return $user->can('productos.ver');
    }

    public function create(User $user): bool
    {
        return $user->can('productos.gestionar');
    }

    public function update(User $user, Sku $sku): bool
    {
        return $user->can('productos.gestionar');
    }

    /** Crear y actualizar muchos a la vez desde un archivo. */
    public function cargar(User $user): bool
    {
        return $user->can('productos.cargar');
    }

    /** Los SKU no se borran: se desactivan, para conservar el historial de órdenes. */
    public function delete(User $user, Sku $sku): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Sku $sku): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
