<?php

namespace App\Policies;

use App\Models\ListaPrecio;
use App\Models\User;

class ListaPrecioPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('listas.ver');
    }

    public function view(User $user, ListaPrecio $lista): bool
    {
        return $user->can('listas.ver');
    }

    public function create(User $user): bool
    {
        return $user->can('listas.gestionar');
    }

    public function update(User $user, ListaPrecio $lista): bool
    {
        return $user->can('listas.gestionar');
    }

    /** Las listas no se borran: se desactivan. */
    public function delete(User $user, ListaPrecio $lista): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
