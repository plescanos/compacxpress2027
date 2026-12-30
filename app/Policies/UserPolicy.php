<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('usuarios.ver');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('usuarios.ver');
    }

    public function create(User $user): bool
    {
        return $user->can('usuarios.gestionar');
    }

    /**
     * A un usuario de IT solo lo edita alguien de IT, aunque además sea superusuario.
     * A los demás superusuarios solo los edita otro superusuario.
     */
    public function update(User $user, User $model): bool
    {
        return $user->can('usuarios.gestionar') && match (true) {
            $model->isIt() => $user->canManageIt(),
            $model->isSuperusuario() => $user->isSuperusuario(),
            default => true,
        };
    }

    /** Descargar todos los clientes en un archivo. */
    public function respaldarClientes(User $user): bool
    {
        return $user->can('usuarios.respaldar_clientes');
    }

    /** Cambiar muchos clientes a la vez desde un archivo. */
    public function actualizarClientes(User $user): bool
    {
        return $user->can('usuarios.actualizar_clientes');
    }

    /** Ver quién descargó o actualizó la base: lo ve quien puede hacer alguna de las dos cosas. */
    public function verRegistroClientes(User $user): bool
    {
        return $this->respaldarClientes($user) || $this->actualizarClientes($user);
    }

    /** Los usuarios no se borran: se desactivan, para conservar el historial de órdenes. */
    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
