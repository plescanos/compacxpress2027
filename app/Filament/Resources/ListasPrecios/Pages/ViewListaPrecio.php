<?php

namespace App\Filament\Resources\ListasPrecios\Pages;

use App\Filament\Resources\ListasPrecios\ListaPrecioResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

/** La lista como la ve quien la consulta: solo los precios finales. */
class ViewListaPrecio extends ViewRecord
{
    protected static string $resource = ListaPrecioResource::class;

    public function getTitle(): string
    {
        return "Lista de precios {$this->getRecord()->nombre}";
    }

    public function getSubheading(): string
    {
        return 'Precios para el consumidor final, con IVA y el flete del franquiciado elegido, al '.now('America/Guayaquil')->format('d/m/Y').'.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(ListaPrecioResource::avisos());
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
