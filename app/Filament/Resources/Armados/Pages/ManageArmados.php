<?php

namespace App\Filament\Resources\Armados\Pages;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Componentes\ComponenteResource;
use App\Models\Armado;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

class ManageArmados extends ManageRecords
{
    protected static string $resource = ArmadoResource::class;

    protected static ?string $title = ArmadoResource::MENU;

    public function getSubheading(): string
    {
        return 'Cada envase es una combinación de piezas: caneca + tapa + etiqueta + sello. Su número son los tres últimos del código del SKU: C-DA09-004 viene en el envase 004. Aquí se define qué lleva cada uno y para qué tipo de cliente es. Los cambios valen enseguida para todos sus SKU.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('historial')
                ->label('Ver historial')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(ArmadoResource::getUrl('historial')),
            Action::make('piezas')
                ->label('Ver piezas')
                ->tooltip('Canecas, tapas, accesorios, etiquetas y sellos para armar envases')
                ->icon(Heroicon::OutlinedPuzzlePiece)
                ->color('gray')
                ->url(ComponenteResource::getUrl()),
            CreateAction::make()
                ->using(fn (array $data): Armado => (new Armado)->guardarCon(Arr::except($data, 'partes'), $data['partes'] ?? [])),
        ];
    }
}
