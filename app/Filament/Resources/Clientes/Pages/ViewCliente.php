<?php

namespace App\Filament\Resources\Clientes\Pages;

use App\Filament\Resources\Clientes\ClienteResource;
use App\Filament\Resources\Clientes\Schemas\ClienteForm;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** Consulta para los roles que ven clientes pero no los gestionan. */
class ViewCliente extends ViewRecord
{
    protected static string $resource = ClienteResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, 'acceso' => ClienteForm::datosDeAcceso($this->getRecord())];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Regresar')
                ->color('gray')
                ->url($this->getResourceUrl()),
            Action::make('productos')
                ->label('Productos y precios')
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->color('gray')
                ->url(fn (): string => ClienteResource::getUrl('productos', ['record' => $this->getRecord()])),
            EditAction::make(),
        ];
    }
}
