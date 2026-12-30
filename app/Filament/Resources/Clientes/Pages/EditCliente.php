<?php

namespace App\Filament\Resources\Clientes\Pages;

use App\Filament\Concerns\ConfirmaCodigo;
use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Clientes\Schemas\ClienteForm;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class EditCliente extends EditRecord
{
    use ConfirmaCodigo;
    use SavesAndCloses;

    protected static string $resource = ClienteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('productos')
                ->label('Productos y precios')
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->color('gray')
                ->url(fn (): string => ClienteResource::getUrl('productos', ['record' => $this->getRecord()])),
        ];
    }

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

    /** No deja la clave escrita en pantalla. */
    protected function afterSave(): void
    {
        $this->data['acceso']['password'] = null;
    }
}
