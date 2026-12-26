<?php

namespace App\Filament\Resources\Clientes\Pages;

use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Clientes\Schemas\ClienteForm;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditCliente extends EditRecord
{
    use SavesAndCloses;

    protected static string $resource = ClienteResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, 'acceso' => ClienteForm::datosDeAcceso($this->getRecord())];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        DB::transaction(function () use ($record, $data): void {
            $record->user->update($data['acceso']);
            $record->update(Arr::except($data, 'acceso'));
        });

        return $record;
    }

    /** Muestra la ciudad con el formato guardado y no deja la clave escrita en pantalla. */
    protected function afterSave(): void
    {
        $this->data['acceso']['ciudad'] = $this->getRecord()->user->ciudad;
        $this->data['acceso']['password'] = null;
    }
}
