<?php

namespace App\Filament\Forms;

use App\Support\Ciudad;
use Filament\Forms\Components\Select;

/**
 * Ciudad con sugerencias al escribir: primero las ya registradas y, si ninguna coincide, las del Ecuador.
 * Si tampoco está ahí, se puede agregar. La lista desplegable es propia porque la del navegador (datalist)
 * no se muestra igual en todos y la puede tapar su autocompletado de direcciones.
 */
class CampoCiudad extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Ciudad')
            ->searchable()
            ->searchDebounce(300)
            ->options(fn (): array => Ciudad::opciones())
            ->getSearchResultsUsing(function (string $search): array {
                $ciudades = Ciudad::buscar($search);
                $nueva = Ciudad::slug($search);

                return $ciudades === [] && $nueva !== null && strlen($nueva) <= 100
                    ? [$nueva => Ciudad::nombre($nueva).' (nueva)']
                    : $ciudades;
            })
            ->getOptionLabelUsing(fn (?string $value): ?string => Ciudad::nombre($value))
            ->placeholder('Elija o busque')
            ->searchPrompt('Escriba las primeras letras')
            ->helperText('Escriba las primeras letras. Si no sale, escríbala completa y elíjala como "nueva".');
    }
}
