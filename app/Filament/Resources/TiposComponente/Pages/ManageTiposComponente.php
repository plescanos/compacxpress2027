<?php

namespace App\Filament\Resources\TiposComponente\Pages;

use App\Filament\Resources\TiposComponente\TipoComponenteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTiposComponente extends ManageRecords
{
    protected static string $resource = TipoComponenteResource::class;

    protected static ?string $title = 'Tipos de pieza';

    public function getSubheading(): string
    {
        return 'Qué clases de piezas puede llevar un envase. Si crea una, como Válvula, aparece su pestaña en Piezas y su campo en cada envase. Se puede borrar solo si no tiene piezas.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
