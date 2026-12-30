<?php

namespace App\Filament\Resources\Armados\Pages;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Models\Armado;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

class ManageArmados extends ManageRecords
{
    protected static string $resource = ArmadoResource::class;

    public function getSubheading(): string
    {
        return 'Qué lleva cada caneca según los tres últimos números del código del SKU (007 en G-DA05-007), y para qué tipo de cliente es la combinación. Los cambios valen enseguida para todos sus SKU. Las partes que se pueden elegir se definen en "Gestión de envases".';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('historial')
                ->label('Ver historial')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(ArmadoResource::getUrl('historial')),
            CreateAction::make()
                ->using(fn (array $data): Armado => (new Armado)->guardarCon(Arr::except($data, 'partes'), $data['partes'] ?? [])),
        ];
    }
}
