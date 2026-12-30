<?php

namespace App\Policies;

use App\Models\ListaProducto;
use App\Models\User;

class ListaProductoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('listas.ver');
    }

    public function view(User $user, ListaProducto $lista): bool
    {
        return $user->can('listas.ver');
    }

    public function create(User $user): bool
    {
        return $user->can('listas.gestionar');
    }

    public function update(User $user, ListaProducto $lista): bool
    {
        return $user->can('listas.gestionar');
    }

    /** Las listas no se borran: se desactivan. */
    public function delete(User $user, ListaProducto $lista): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
