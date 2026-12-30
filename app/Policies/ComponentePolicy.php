<?php

namespace App\Policies;

use App\Models\Componente;
use App\Models\TipoComponente;
use App\Models\User;

/** Partes de los envases y sus tipos: mismos permisos que los SKU. Solo se borran si nada las usa. */
class ComponentePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('productos.gestionar');
    }

    public function create(User $user): bool
    {
        return $user->can('productos.gestionar');
    }

    public function update(User $user, Componente|TipoComponente $registro): bool
    {
        return $user->can('productos.gestionar');
    }

    public function delete(User $user, Componente|TipoComponente $registro): bool
    {
        return $user->can('productos.gestionar') && ($registro instanceof TipoComponente
            ? $registro->slug !== TipoComponente::ENVASE && ! $registro->componentes()->exists()
            : ! $registro->armados()->exists());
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
