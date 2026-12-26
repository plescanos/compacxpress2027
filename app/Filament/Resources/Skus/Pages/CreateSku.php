<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Resources\Skus\SkuResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSku extends CreateRecord
{
    protected static string $resource = SkuResource::class;

    /** Último peso que propuso el formulario: mientras siga puesto, se actualiza con el contenido. */
    public ?float $pesoPropuesto = null;
}
