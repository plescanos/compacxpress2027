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
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageComponentes extends ManageRecords
{
    private const TODOS = 'todos';

    protected static string $resource = ComponenteResource::class;

    protected static ?string $title = ComponenteResource::MENU;

    public function getSubheading(): string
    {
        return 'Las partes con las que se arma cada caneca o bidón: envases, tapas, accesorios, etiquetas y sellos. Defínalas aquí y combínelas en "Armados de canecas", donde se dice para qué tipo de cliente es cada combinación.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('armados')
                ->label('Ver armados')
                ->icon(Heroicon::OutlinedPuzzlePiece)
                ->color('gray')
                ->url(ArmadoResource::getUrl()),
            Action::make('crearArmado')
                ->label('Crear armado')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->color('gray')
                ->tooltip('Para una terminación de código que todavía no existe, como 011')
                ->url(ArmadoResource::urlCrear()),
            CreateAction::make()
                ->label('Agregar componente')
                ->modalHeading('Agregar componente'),
        ];
    }

    /** @return array<string, Tab> una por tipo; los tipos nuevos aparecen solos */
    public function getTabs(): array
    {
        $totales = Componente::query()->toBase()->selectRaw('tipo, count(*) as total')->groupBy('tipo')->pluck('total', 'tipo');

        return [
            self::TODOS => Tab::make('Todos')->badge($totales->sum()),
            ...TipoComponente::ordenados()->mapWithKeys(fn (TipoComponente $tipo): array => [
                $tipo->slug => Tab::make($tipo->plural)
                    ->badge($totales->get($tipo->slug, 0))
                    ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tipo', $tipo->slug)),
            ])->all(),
        ];
    }

    /** El de la pestaña abierta, o null en "Todos". */
    public function tipoElegido(): ?string
    {
        return blank($this->activeTab) || $this->activeTab === self::TODOS ? null : $this->activeTab;
    }
}
