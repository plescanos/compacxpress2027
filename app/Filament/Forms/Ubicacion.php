<?php

namespace App\Filament\Forms;

use App\Models\Categoria;
use App\Models\Presentacion;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Lugar de una categoría o presentación en su lista, sin escribir números de orden.
 *
 * Al crear una presentación con tamaño, pregunta si va entre la menor y la mayor de su misma unidad.
 */
final class Ubicacion
{
    private const AL_PRINCIPIO = 0;

    /**
     * @param  class-string<Categoria|Presentacion>  $modelo
     * @return array<Component>
     */
    public static function campos(string $modelo): array
    {
        $sugerencia = fn (Get $get, string $operation): ?array => $operation === 'create' ? $modelo::lugarPara((string) $get('nombre')) : null;

        return [
            Hidden::make('eligio_lugar')->default(false)->dehydrated(false),
            Aviso::make(fn (Get $get, string $operation): string => '¿Quiere ubicarla '.($sugerencia($get, $operation)['texto'] ?? '').'?')
                ->key('avisoUbicacion')
                ->description('Por su tamaño, ese es su lugar en la lista. Si guarda sin elegir, quedará ahí.')
                ->visible(fn (Get $get, string $operation): bool => ! $get('eligio_lugar') && $sugerencia($get, $operation) !== null)
                ->actions([
                    Action::make('aceptarUbicacion')
                        ->label('Sí, ubicarla ahí')
                        ->button()
                        ->action(function (Get $get, Set $set, string $operation) use ($sugerencia): void {
                            $set('ubicacion', $sugerencia($get, $operation)['anterior']->id ?? self::AL_PRINCIPIO);
                            $set('eligio_lugar', true);
                        }),
                    Action::make('elegirOtraUbicacion')
                        ->label('Elegir otro lugar')
                        ->button()
                        ->color('gray')
                        ->action(function (Set $set): void {
                            $set('ubicacion', null);
                            $set('eligio_lugar', true);
                        }),
                ]),
            Select::make('ubicacion')
                ->label('Lugar en la lista')
                ->options(fn (Categoria|Presentacion|null $record): array => [self::AL_PRINCIPIO => 'Al principio']
                    + $modelo::ordenadas($record)->mapWithKeys(fn (Categoria|Presentacion $otra): array => [$otra->id => "Después de {$otra->nombre}"])->all())
                ->searchable()
                ->placeholder(fn (Get $get): string => $get('eligio_lugar') ? 'Elija después de cuál va' : 'Al final')
                ->required(fn (Get $get, string $operation): bool => $operation === 'edit' || (bool) $get('eligio_lugar'))
                ->visible(fn (Get $get, string $operation): bool => $get('eligio_lugar') || $sugerencia($get, $operation) === null)
                ->helperText('También puede arrastrarla en la lista, con el botón "Ordenar arrastrando".')
                ->dehydrated(false)
                ->afterStateHydrated(fn (Select $component, Categoria|Presentacion|null $record): Select => $component->state($record === null ? null : $record->anterior()->id ?? self::AL_PRINCIPIO))
                ->saveRelationshipsUsing(function (Categoria|Presentacion $record, mixed $state): void {
                    // Sin cambios no se mueve; vacío al crear, ya quedó al final.
                    if (filled($state) && (int) $state !== ($record->anterior()->id ?? self::AL_PRINCIPIO)) {
                        $record->ubicarDespuesDe($record::query()->find((int) $state));
                    }
                }),
        ];
    }

    /** Al cambiar el nombre, la sugerencia es otra: se vuelve a preguntar. */
    public static function olvidar(Set $set): void
    {
        $set('eligio_lugar', false);
        $set('ubicacion', null);
    }
}
