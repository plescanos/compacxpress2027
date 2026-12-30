<?php

namespace App\Filament\Resources\Armados\Pages;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Models\CambioArmado;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Quién cambió un armado, una de sus partes, o la excepción de un SKU o de un cliente, y qué valor había antes. Es solo de consulta. */
class HistorialArmados extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = ArmadoResource::class;

    protected static ?string $title = 'Historial de envases y armados';

    protected static ?string $breadcrumb = 'Historial';

    public function getSubheading(): string
    {
        return 'Cada cambio en los componentes y los armados, en el "para quién" de un SKU y en lo que se permite a un cliente fuera de su tipo. Se llena solo y no se puede cambiar ni borrar desde el sistema.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('Regresar')->color('gray')->url(ArmadoResource::getUrl()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CambioArmado::query())
            ->columns([
                TextColumn::make('created_at')->label('Fecha y hora')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('nombre')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('cargo')->label('Cargo')->placeholder('—')->searchable(),
                TextColumn::make('referencia')->label('Qué cambió')->state(fn (CambioArmado $record): string => $record->titulo())->searchable(),
                TextColumn::make('cambios')->label('Antes y después')->state(fn (CambioArmado $record): array => $record->textos())->listWithLineBreaks()->wrap(),
            ])
            ->defaultSort(fn ($query) => $query->latest()->latest('id'))
            ->filters([
                SelectFilter::make('tipo')->label('En')->options(CambioArmado::TIPOS),
            ])
            ->emptyStateHeading('Todavía no hay cambios')
            ->emptyStateDescription('Aquí aparecerá cada cambio, con quién lo hizo y el valor anterior.');
    }
}
