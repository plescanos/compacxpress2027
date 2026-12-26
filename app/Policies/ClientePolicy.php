<?php

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;

class ClientePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('clientes.ver');
    }

    public function view(User $user, Cliente $cliente): bool
    {
        return $user->can('clientes.ver');
    }

    public function create(User $user): bool
    {
        return $user->can('clientes.gestionar');
    }

    /** El formulario también cambia el correo y la clave del usuario: se respeta el bloqueo del rol IT. */
    public function update(User $user, Cliente $cliente): bool
    {
        return $user->can('clientes.gestionar') && (! $cliente->user->isIt() || $user->canManageIt());
    }

    /** Los clientes no se borran: se desactivan, para conservar el historial de órdenes. */
    public function delete(User $user, Cliente $cliente): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Cliente $cliente): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
