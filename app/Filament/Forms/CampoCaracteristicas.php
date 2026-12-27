<?php

namespace App\Filament\Forms;

use App\Support\Caracteristicas;
use App\Support\Catalogo;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;

/** Pares de nombre y valor de un SKU ("Tapa": "Con dispensador"), con sugerencias y sin una lista cerrada. */
class CampoCaracteristicas extends Repeater
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Características')
            ->helperText('Opcional. Lo que distingue a este SKU de otro parecido: la tapa, la etiqueta que le pone la fábrica, el color, el aroma... Elija una de la lista o escriba otra.')
            ->addActionLabel('Agregar una característica')
            ->defaultItems(0)
            ->reorderable(false)
            ->columns(2)
            ->live()
            ->schema([
                $this->campo('nombre', 'Característica', fn (): array => array_map(strval(...), array_keys(Caracteristicas::conocidas())))
                    ->placeholder('Tapa, color, aroma...'),
                $this->campo('valor', 'Cómo es', function (Get $get): array {
                    $conocidas = Caracteristicas::conocidas();

                    return $conocidas[Caracteristicas::nombreConocido((string) $get('nombre'), $conocidas) ?? ''] ?? [];
                }),
            ])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                $nombres = collect($value)->pluck('nombre')->filter();
                $repetido = $nombres->first(fn (string $nombre): bool => $nombres->filter(fn (string $otro): bool => Caracteristicas::clave($otro) === Caracteristicas::clave($nombre))->count() > 1);

                if ($repetido !== null) {
                    $fail("La característica \"{$repetido}\" está dos veces. Deje solo una.");
                }
            });
    }

    /** @param  Closure  $textos  lo que se sugiere */
    private function campo(string $nombre, string $etiqueta, Closure $textos): Select
    {
        return Select::make($nombre)
            ->label($etiqueta)
            ->required()
            ->live()
            ->searchable()
            ->searchDebounce(300)
            ->options(fn (Select $component): array => self::opciones($component->evaluate($textos)))
            ->getSearchResultsUsing(fn (Select $component, string $search): array => self::buscar($component->evaluate($textos), $search))
            ->getOptionLabelUsing(fn (?string $value): ?string => $value)
            ->placeholder('Elija o escriba')
            ->searchPrompt('Escriba para buscar o agregar')
            ->noOptionsMessage('Todavía no hay ninguna: escríbala para agregarla');
    }

    /**
     * @param  list<string>  $textos
     * @return array<string, string>
     */
    private static function opciones(array $textos): array
    {
        return array_combine($textos, $textos);
    }

    /**
     * Las que contienen lo escrito y, si no hay una igual, la opción de agregarla.
     *
     * @param  list<string>  $textos
     * @return array<string, string>
     */
    private static function buscar(array $textos, string $buscado): array
    {
        $buscado = Caracteristicas::limpiar($buscado);
        $clave = Str::lower(Str::ascii($buscado));
        $opciones = self::opciones(array_values(array_filter($textos, fn (string $texto): bool => str_contains(Str::lower(Str::ascii($texto)), $clave))));

        if (Catalogo::slug($buscado) === '' || mb_strlen($buscado) > Caracteristicas::LARGO_MAXIMO || Caracteristicas::igual($buscado, $textos) !== null) {
            return $opciones;
        }

        return $opciones + [$buscado => "Agregar \"{$buscado}\""];
    }
}
