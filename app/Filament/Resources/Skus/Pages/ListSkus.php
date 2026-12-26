<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Resources\Skus\SkuResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSkus extends ListRecords
{
    protected static string $resource = SkuResource::class;

    public function getSubheading(): string
    {
        return 'Un SKU es lo que se vende, sea un solo producto o varios juntos. El precio que ve aquí es el base, sin transporte ni precios especiales. Los SKU no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
