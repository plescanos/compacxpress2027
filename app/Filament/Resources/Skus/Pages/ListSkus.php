<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Resources\Skus\SkuResource;
use App\Models\Sku;
use App\Support\ReparacionSkus;
use App\Support\ReparadorTextos;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSkus extends ListRecords
{
    protected static string $resource = SkuResource::class;

    public function getSubheading(): string
    {
        return 'Un SKU es lo que se vende, sea un solo producto o varios juntos. El PVP que ve aquí incluye IVA, sin transporte ni precios especiales. Los SKU no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        $danados = RepararTextos::canAccess() ? count(array_filter(ReparacionSkus::buscar()->encontrados(), fn (array $texto): bool => $texto['estado'] !== ReparadorTextos::IGUAL)) : 0;

        return [
            Action::make('repararTextos')
                ->label("Reparar textos ({$danados})")
                ->icon(Heroicon::OutlinedWrench)
                ->color('warning')
                ->tooltip('Hay textos con símbolos dañados, como "limÃ³n". Solo lo ve IT.')
                ->visible($danados > 0)
                ->url(SkuResource::getUrl('reparar-textos')),
            Action::make('cargar')
                ->label('Cargar SKU')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->tooltip('Cree o actualice muchos SKU a la vez desde Excel o CSV')
                ->visible(fn (): bool => auth()->user()->can('cargar', Sku::class))
                ->url(SkuResource::getUrl('cargar')),
            CreateAction::make(),
        ];
    }
}
