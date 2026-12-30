<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\AccionClientes;
use App\Filament\Resources\Users\UserResource;
use App\Models\RegistroClientes;
use App\Models\User;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Quién descargó o actualizó la base de clientes. Es solo de consulta. */
class RegistroDeClientes extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Registro de la base de datos de clientes';

    protected static ?string $breadcrumb = 'Registro de clientes';

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters) && auth()->user()->can('verRegistroClientes', User::class);
    }

    public function getSubheading(): string
    {
        return 'Quién descargó o actualizó la base de datos de clientes. Se llena solo y no se puede cambiar ni borrar desde el sistema.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(RegistroClientes::query())
            ->columns([
                TextColumn::make('created_at')->label('Fecha y hora')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('nombre')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('cargo')->label('Cargo')->searchable(),
                TextColumn::make('accion')->label('Qué hizo')->badge(),
                TextColumn::make('clientes')->label('Clientes')->numeric()->alignEnd(),
                TextColumn::make('archivo')->label('Archivo')->searchable()->wrap(),
            ])
            ->defaultSort(fn ($query) => $query->latest()->latest('id'))
            ->filters([
                SelectFilter::make('accion')->label('Qué hizo')->options(AccionClientes::class),
            ])
            ->emptyStateHeading('Todavía no hay registros')
            ->emptyStateDescription('Aquí aparecerá cada descarga y cada actualización de la base de datos de clientes.');
    }
}
