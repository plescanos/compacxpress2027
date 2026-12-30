<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Actions\RespaldarClientesAction;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): string
    {
        return 'Personal de la empresa y clientes que entran al sistema. Los usuarios no se borran: se desactivan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('registroClientes')
                ->label('Ver registro')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->tooltip('Quién descargó o actualizó la base de datos de clientes, y cuándo')
                ->visible(fn (): bool => auth()->user()->can('verRegistroClientes', User::class))
                ->url(UserResource::getUrl('registro-clientes')),
            RespaldarClientesAction::make(),
            Action::make('actualizarClientes')
                ->label('Actualizar base de datos de clientes')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->tooltip('Cambie muchos clientes a la vez desde Excel o CSV')
                ->visible(fn (): bool => auth()->user()->can('actualizarClientes', User::class))
                ->url(UserResource::getUrl('actualizar-clientes')),
            CreateAction::make(),
        ];
    }
}
