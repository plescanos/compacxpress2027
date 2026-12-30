<?php

namespace App\Filament\Resources\ListasRentabilidad\Pages;

use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\ListasRentabilidad\ListaRentabilidadResource;
use App\Filament\Resources\ListasRentabilidad\Widgets\PreciosDeCompra;
use Filament\Resources\Pages\EditRecord;

class EditListaRentabilidad extends EditRecord
{
    use SavesAndCloses;

    protected static string $resource = ListaRentabilidadResource::class;

    protected function getFooterWidgets(): array
    {
        return [PreciosDeCompra::class];
    }

    /** Los precios de abajo dependen del porcentaje. */
    protected function afterSave(): void
    {
        $this->dispatch('rentabilidad-guardada')->to(PreciosDeCompra::class);
    }
}
