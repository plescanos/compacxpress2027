<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        // El superusuario puede todo, salvo borrar (ni siquiera él).
        if (in_array($ability, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'], true)) {
            return null;
        }

        return $user->isSuperusuario() ? true : null;
    }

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

    /** A un superusuario solo lo edita otro superusuario (ver before). */
    public function update(User $user, User $model): bool
    {
        return $user->can('usuarios.gestionar') && ! $model->isSuperusuario();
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
