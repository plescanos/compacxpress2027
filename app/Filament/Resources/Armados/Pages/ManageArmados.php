<?php

namespace App\Filament\Resources\Armados\Pages;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Models\Armado;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageArmados extends ManageRecords
{
    protected static string $resource = ArmadoResource::class;

    public function getSubheading(): string
    {
        return 'Qué lleva cada caneca según los tres últimos números de su código, y para qué clientes es. Sello de todas: '.mb_strtolower(Armado::SELLO).'. Los cambios valen enseguida para todos sus SKU.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('historial')
                ->label('Ver historial')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(ArmadoResource::getUrl('historial')),
            CreateAction::make(),
        ];
    }
}
