<?php

namespace App\Filament\Resources\TiposComponente\Pages;

use App\Filament\Resources\TiposComponente\TipoComponenteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTiposComponente extends ManageRecords
{
    protected static string $resource = TipoComponenteResource::class;

    protected static ?string $title = 'Tipos de componente';

    public function getSubheading(): string
    {
        return 'Qué clases de partes puede llevar un armado. Si crea una, como Válvula, aparece su pestaña en Gestión de envases y su campo en cada armado. Se puede borrar solo si no tiene componentes.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
