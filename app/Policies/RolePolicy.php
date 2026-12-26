<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use Illuminate\Auth\Access\Response;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.gestionar');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can('roles.gestionar');
    }

    public function create(User $user): bool
    {
        return $user->can('roles.gestionar');
    }

    /** El rol IT solo lo cambia alguien de IT. */
    public function update(User $user, Role $role): bool
    {
        return $user->can('roles.gestionar') && ($role->name !== Access::ROLE_IT || $user->canManageIt());
    }

    public function delete(User $user, Role $role): Response
    {
        return match (true) {
            ! $user->can('roles.gestionar') => Response::deny(),
            $role->isSystem() => Response::deny('Los roles del sistema no se pueden borrar.'),
            $role->users()->exists() => Response::deny('Hay usuarios con este rol. Quíteselo primero para poder borrarlo.'),
            default => Response::allow(),
        };
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
