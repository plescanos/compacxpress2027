<?php

namespace App\Filament\Resources\ListasProductos\Pages;

use App\Filament\Resources\ListasProductos\ListaProductoResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Consulta para los roles que ven las listas pero no las gestionan. */
class ViewListaProducto extends ViewRecord
{
    protected static string $resource = ListaProductoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Regresar')
                ->color('gray')
                ->url($this->getResourceUrl()),
            EditAction::make(),
        ];
    }
}
