<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserType;
use App\Filament\Concerns\ProponeCodigo;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\Access;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use ProponeCodigo;

    protected static string $resource = UserResource::class;

    /** Un cliente queda igual si se crea aquí o en Clientes: con su rol, aunque no se haya elegido ninguno. */
    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->getRecord();

        if ($user->tipo_usuario === UserType::Cliente && $user->roles()->doesntExist()) {
            $user->assignRole(Access::ROLE_CLIENTE);
        }
    }
}
