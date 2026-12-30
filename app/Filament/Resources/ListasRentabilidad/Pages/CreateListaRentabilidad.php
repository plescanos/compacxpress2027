<?php

namespace App\Filament\Resources\ListasRentabilidad\Pages;

use App\Filament\Resources\ListasRentabilidad\ListaRentabilidadResource;
use Filament\Resources\Pages\CreateRecord;

class CreateListaRentabilidad extends CreateRecord
{
    protected static string $resource = ListaRentabilidadResource::class;

    /** Sigue en la edición, donde están los precios. */
    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('edit', ['record' => $this->getRecord()]);
    }
}
