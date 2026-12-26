<?php

namespace App\Filament\Resources\Skus\Pages;

use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\Skus\SkuResource;
use Filament\Resources\Pages\EditRecord;

class EditSku extends EditRecord
{
    use SavesAndCloses;

    protected static string $resource = SkuResource::class;
}
