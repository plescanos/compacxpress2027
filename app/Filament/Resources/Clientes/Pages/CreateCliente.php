<?php

namespace App\Filament\Resources\Clientes\Pages;

use App\Enums\UserType;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Models\Cliente;
use App\Models\User;
use App\Support\Access;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateCliente extends CreateRecord
{
    protected static string $resource = ClienteResource::class;

    /** Último código que propuso el formulario: mientras siga puesto, se actualiza con el nombre y el tipo. */
    public ?string $codigoPropuesto = null;

    /** Crea el usuario del portal; su registro de cliente nace con él (User::booted) y aquí se completa. */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Cliente {
            $user = User::create([...$data['acceso'], 'tipo_usuario' => UserType::Cliente]);
            $user->assignRole(Access::ROLE_CLIENTE);

            $cliente = $user->cliente()->firstOrFail();
            $cliente->update(Arr::except($data, 'acceso'));

            return $cliente;
        });
    }
}
