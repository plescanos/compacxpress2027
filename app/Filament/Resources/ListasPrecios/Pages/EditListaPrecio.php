<?php

namespace App\Filament\Resources\ListasPrecios\Pages;

use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\ListasPrecios\ListaPrecioResource;
use App\Filament\Resources\ListasPrecios\RelationManagers\SkusRelationManager;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditListaPrecio extends EditRecord
{
    use SavesAndCloses;

    protected static string $resource = ListaPrecioResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()->label('Ver precios')];
    }

    /** Los franquiciados de abajo dependen de la ciudad. */
    protected function afterSave(): void
    {
        $this->dispatch('lista-guardada')->to(SkusRelationManager::class);
    }
}
