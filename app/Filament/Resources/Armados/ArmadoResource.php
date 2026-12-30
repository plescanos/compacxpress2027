<?php

namespace App\Filament\Resources\Armados;

use App\Enums\ClientType;
use App\Filament\Resources\Armados\Pages\HistorialArmados;
use App\Filament\Resources\Armados\Pages\ManageArmados;
use App\Filament\Resources\Componentes\ComponenteResource;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\Armado;
use App\Models\Componente;
use App\Models\TipoComponente;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/** Panel de armados de canecas: qué lleva cada terminación del código y para quién es. */
class ArmadoResource extends Resource
{
    protected static ?string $model = Armado::class;

    protected static ?string $slug = 'armados';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?string $navigationLabel = 'Armados de canecas';

    protected static ?string $modelLabel = 'armado';

    protected static ?string $pluralModelLabel = 'armados de canecas';

    protected static ?string $recordTitleAttribute = 'terminacion';

    protected static string|\UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $navigationParentItem = ComponenteResource::MENU;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('terminacion')
                ->label('Terminación del código')
                ->required()
                ->length(3)
                ->regex('/^\d{3}$/')
                ->validationMessages(['regex' => 'Son tres números, como 011.'])
                ->unique(ignoreRecord: true)
                ->placeholder('011')
                ->columnSpanFull()
                ->disabledOn('edit')
                ->helperText(fn (string $operation): string => $operation === 'edit'
                    ? 'No cambia, porque los SKU la usan.'
                    : 'Los tres últimos números del código: 007 en G-DA05-007. Se asignará a las canecas que ya la tengan.'),
            ...TipoComponente::ordenados()->map(self::campoPartes(...))->all(),
            self::campoTipos()
                ->label('Para quién es')
                // Quien no es de IT no debe ver un valor de relleno ni tomarlo por una decisión.
                ->visible(fn (?Armado $record): bool => ! $record?->por_confirmar || User::veAvisosDeIt())
                ->live()
                ->afterStateUpdated(fn (Set $set): mixed => $set('por_confirmar', false))
                ->helperText('Vacío es para todos. El sistema avisa si un cliente de otro tipo tiene este producto, pero no se lo quita. Un SKU puede tener su propia excepción, y a un cliente en particular se le puede permitir desde su pantalla de Productos.')
                ->columnSpanFull(),
            Toggle::make('por_confirmar')
                ->label('"Para quién es" es provisional')
                ->visible(fn (): bool => User::veAvisosDeIt())
                ->helperText('Solo lo ve IT. Mientras esté encendido, los demás leen "Por definir" y no reciben avisos. Se apaga solo al cambiar para quién es.')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('terminacion')->label('Terminación')->weight('bold')->searchable()->sortable(),
                ...TipoComponente::ordenados()->map(fn (TipoComponente $tipo): TextColumn => TextColumn::make("partes_{$tipo->slug}")
                    ->label($tipo->varios ? $tipo->plural : $tipo->nombre)
                    ->state(fn (Armado $record): ?string => $record->componentesDe($tipo->slug)->pluck('nombre')->implode(', ') ?: null)
                    ->placeholder('—')
                    ->toggleable()
                    ->wrap())->all(),
                TextColumn::make('para_quien')
                    ->label('Para quién')
                    ->state(fn (Armado $record): string => $record->paraQuien())
                    ->description(fn (Armado $record): ?string => $record->por_confirmar && User::veAvisosDeIt() ? 'Provisional' : null)
                    ->color(fn (Armado $record): ?string => $record->por_confirmar && User::veAvisosDeIt() ? 'warning' : null)
                    ->wrap(),
                TextColumn::make('skus_count')
                    ->label('SKU')
                    ->counts('skus')
                    ->url(fn (Armado $record): string => SkuResource::getUrl('index', ['filters' => ['armado' => ['value' => $record->terminacion]]]))
                    ->color('primary')
                    ->alignEnd(),
            ])
            ->defaultSort('terminacion')
            ->paginated(false)
            ->filters([
                Filter::make('por_confirmar')
                    ->label('Provisionales')
                    ->visible(fn (): bool => User::veAvisosDeIt())
                    ->query(fn (Builder $query): Builder => $query->where('por_confirmar', true)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, Armado $record): array => [
                        ...($record->por_confirmar && ! User::veAvisosDeIt() ? array_diff_key($data, array_flip(['tipos_cliente', 'por_confirmar'])) : $data),
                        'partes' => TipoComponente::ordenados()->mapWithKeys(fn (TipoComponente $tipo): array => [
                            $tipo->slug => $tipo->varios ? $record->componentesDe($tipo->slug)->modelKeys() : $record->componentesDe($tipo->slug)->first()?->id,
                        ])->all(),
                    ])
                    ->using(fn (Armado $record, array $data): Armado => $record->guardarCon(Arr::except($data, 'partes'), $data['partes'] ?? [])),
                DeleteAction::make()
                    ->modalDescription('Se puede borrar porque ningún SKU lo usa.'),
            ]);
    }

    /** Uno o varios tipos de cliente. También lo usa la excepción de un SKU. */
    public static function campoTipos(): Select
    {
        return Select::make('tipos_cliente')
            ->multiple()
            ->options(ClientType::class);
    }

    /** Un campo por cada tipo de componente, con los del catálogo y la opción de agregar otro sin salir. */
    private static function campoPartes(TipoComponente $tipo): Select
    {
        $activos = fn (): Builder => Componente::query()->where('tipo', $tipo->slug)->where('activo', true);

        return Select::make("partes.{$tipo->slug}")
            ->label($tipo->varios ? $tipo->plural : $tipo->nombre)
            ->multiple($tipo->varios)
            ->required($tipo->obligatorio)
            ->searchable()
            // Uno inactivo se ofrece solo en los armados que ya lo llevan.
            ->options(fn (?Armado $record): array => Componente::query()->where('tipo', $tipo->slug)
                ->where(fn (Builder $query): Builder => $query->where('activo', true)->orWhereIn('id', $record?->componentesDe($tipo->slug)->modelKeys() ?? []))
                ->porTipo()->get()
                ->mapWithKeys(fn (Componente $parte): array => [$parte->id => $parte->nombre.($parte->activo ? '' : ' (inactivo)')])->all())
            // Si hay uno solo, como el sello, un armado nuevo ya lo trae.
            ->default(fn (): int|array|null => $activos()->count() === 1 ? ($tipo->varios ? null : $activos()->value('id')) : null)
            ->placeholder($tipo->varios ? 'Ninguno' : 'Elija')
            ->createOptionForm(ComponenteResource::campos($tipo->slug))
            ->createOptionAction(fn (Action $action): Action => $action->modalHeading("Agregar a {$tipo->plural}")->modalWidth(Width::Large))
            ->createOptionUsing(fn (array $data): int => Componente::query()->create([...$data, 'tipo' => $tipo->slug])->id);
    }

    /** La pantalla de armados con el formulario de este ya abierto. */
    public static function urlEditar(Armado $armado): string
    {
        return self::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $armado->getKey()]);
    }

    /** La pantalla de armados con el formulario de uno nuevo ya abierto. */
    public static function urlCrear(): string
    {
        return self::getUrl('index', ['action' => 'create']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageArmados::route('/'),
            'historial' => HistorialArmados::route('/historial'),
        ];
    }
}
