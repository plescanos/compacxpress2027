<?php

namespace App\Filament\Resources\ListasProductos\Pages;

use App\Filament\Resources\ListasProductos\ListaProductoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListListasProductos extends ListRecords
{
    protected static string $resource = ListaProductoResource::class;

    protected static ?string $title = 'Listas de productos';

    public function getSubheading(): string
    {
        return 'Qué productos se venden a cada cliente. Varios clientes pueden compartir una lista. Los precios no se escriben aquí: salen solos del PVP de cada SKU, el flete del cliente y el factor de flete. Las listas no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
