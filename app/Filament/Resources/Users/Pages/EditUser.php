<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\ConfirmaCodigo;
use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use ConfirmaCodigo;
    use SavesAndCloses;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
        ];
    }
}
