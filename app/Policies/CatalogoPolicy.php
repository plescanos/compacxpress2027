<?php

namespace App\Policies;

use App\Models\Armado;
use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\User;

/** Categorías, presentaciones y armados: mismos permisos que los SKU. Solo se borran si ningún SKU las usa. */
class CatalogoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('productos.gestionar');
    }

    public function create(User $user): bool
    {
        return $user->can('productos.gestionar');
    }

    public function update(User $user, Armado|Categoria|Presentacion $catalogo): bool
    {
        return $user->can('productos.gestionar');
    }

    public function delete(User $user, Armado|Categoria|Presentacion $catalogo): bool
    {
        return $user->can('productos.gestionar') && ! $catalogo->skus()->exists();
    }

    public function reorder(User $user): bool
    {
        return $user->can('productos.gestionar');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
