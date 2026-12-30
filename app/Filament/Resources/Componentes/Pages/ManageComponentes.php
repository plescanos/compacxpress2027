<?php

namespace App\Filament\Resources\Componentes\Pages;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Componentes\ComponenteResource;
use App\Models\Componente;
use App\Models\TipoComponente;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageComponentes extends ManageRecords
{
    private const TODOS = 'todos';

    protected static string $resource = ComponenteResource::class;

    protected static ?string $title = 'Piezas';

    public function getSubheading(): string
    {
        return 'El catálogo de donde se eligen las partes de cada envase: canecas y bidones, tapas, accesorios, etiquetas y sellos. Agregue aquí las que falten y combínelas en "Gestión de envases".';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Regresar a los envases')
                ->color('gray')
                ->url(ArmadoResource::getUrl()),
            CreateAction::make()
                ->label('Agregar pieza')
                ->modalHeading('Agregar pieza'),
        ];
    }

    /** @return array<string, Tab> una por tipo; los tipos nuevos aparecen solos */
    public function getTabs(): array
    {
        $totales = Componente::query()->toBase()->selectRaw('tipo, count(*) as total')->groupBy('tipo')->pluck('total', 'tipo');

        return [
            self::TODOS => Tab::make('Todas')->badge($totales->sum()),
            ...TipoComponente::ordenados()->mapWithKeys(fn (TipoComponente $tipo): array => [
                $tipo->slug => Tab::make($tipo->plural)
                    ->badge($totales->get($tipo->slug, 0))
                    ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tipo', $tipo->slug)),
            ])->all(),
        ];
    }

    /** El de la pestaña abierta, o null en "Todas". */
    public function tipoElegido(): ?string
    {
        return blank($this->activeTab) || $this->activeTab === self::TODOS ? null : $this->activeTab;
    }
}
