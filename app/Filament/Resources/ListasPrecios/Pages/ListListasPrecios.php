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
        return 'Precios para el consumidor final, el que compra a los franquiciados, en cada ciudad. No son los precios a los que compra el franquiciado. El PVP y el volumen salen de SKU, y el flete, de la ficha de cada franquiciado: si cambian ahí, la lista se actualiza sola. Las listas no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
