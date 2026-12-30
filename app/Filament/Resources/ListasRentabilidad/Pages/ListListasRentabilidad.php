<?php

namespace App\Filament\Resources\ListasRentabilidad\Pages;

use App\Filament\Resources\ListasRentabilidad\ListaRentabilidadResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListListasRentabilidad extends ListRecords
{
    protected static string $resource = ListaRentabilidadResource::class;

    protected static ?string $title = 'Gestión de rentabilidad';

    public function getSubheading(): string
    {
        return 'A cuánto compra cada intermediario a la empresa: franquiciado, corporativo, hotelero y los demás. Lo que paga el consumidor final está en Listas de precios. Las listas no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
