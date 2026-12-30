<?php

namespace App\Policies;

use App\Models\ListaRentabilidad;
use App\Models\User;

class ListaRentabilidadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('rentabilidad.ver');
    }

    public function view(User $user, ListaRentabilidad $lista): bool
    {
        return $user->can('rentabilidad.ver');
    }

    public function create(User $user): bool
    {
        return $user->can('rentabilidad.gestionar');
    }

    public function update(User $user, ListaRentabilidad $lista): bool
    {
        return $user->can('rentabilidad.gestionar');
    }

    /** Las listas no se borran: se desactivan. */
    public function delete(User $user, ListaRentabilidad $lista): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
