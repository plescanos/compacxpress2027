<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Role;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = Role::create([
            'name' => Role::nombreInterno($data['etiqueta']),
            'guard_name' => 'web',
            'etiqueta' => $data['etiqueta'],
            'descripcion' => $data['descripcion'] ?? null,
        ]);

        return $role->syncPermissions(RoleForm::permisosMarcados($data['permisos'] ?? []));
    }
}
