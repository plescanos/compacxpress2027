<?php

namespace App\Filament\Resources\ListasPrecios\Pages;

use App\Filament\Resources\ListasPrecios\ListaPrecioResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListListasPrecios extends ListRecords
{
    protected static string $resource = ListaPrecioResource::class;

    protected static ?string $title = 'Listas de precios';

    public function getSubheading(): string
    {
        return 'Precios de venta al público de cada ciudad o local, con IVA y flete. El PVP y el volumen se cambian en SKU, y la lista se actualiza sola. Las listas no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
