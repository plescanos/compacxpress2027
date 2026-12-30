<?php

namespace App\Filament\Resources\ListasProductos\Pages;

use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\ListasProductos\ListaProductoResource;
use Filament\Resources\Pages\EditRecord;

class EditListaProducto extends EditRecord
{
    use SavesAndCloses;

    protected static string $resource = ListaProductoResource::class;
}
