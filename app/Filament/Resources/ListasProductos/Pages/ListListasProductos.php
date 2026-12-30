<?php

namespace App\Filament\Resources\ListasProductos\Pages;

use App\Filament\Resources\ListasProductos\ListaProductoResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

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
        return [
            Action::make('cargar')
                ->label('Cargar desde archivo')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(ListaProductoResource::getUrl('cargar'))
                ->visible(fn (): bool => CargarListaProductos::canAccess()),
            CreateAction::make(),
        ];
    }
}
