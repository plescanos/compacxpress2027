<?php

namespace App\Filament\Resources\Presentaciones\Pages;

use App\Filament\Resources\Presentaciones\PresentacionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePresentaciones extends ManageRecords
{
    protected static string $resource = PresentacionResource::class;

    public function getSubheading(): string
    {
        return 'Cómo viene cada SKU: 1 Galón, 20Kg. Dispensador... El volumen es el número con el que se calcula el flete. Se puede borrar solo si ningún SKU la usa.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
