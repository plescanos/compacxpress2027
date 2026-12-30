<?php

namespace App\Filament\Resources\ListasRentabilidad\Pages;

use App\Filament\Resources\ListasRentabilidad\ListaRentabilidadResource;
use App\Filament\Resources\ListasRentabilidad\Widgets\PreciosDeCompra;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Consulta para los roles que ven la rentabilidad pero no la gestionan. */
class ViewListaRentabilidad extends ViewRecord
{
    protected static string $resource = ListaRentabilidadResource::class;

    protected function getFooterWidgets(): array
    {
        return [PreciosDeCompra::class];
    }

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
