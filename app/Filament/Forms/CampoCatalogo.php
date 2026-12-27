<?php

namespace App\Filament\Forms;

use App\Support\Catalogo;
use Filament\Forms\Components\Select;

/** Lista de categorías, presentaciones, marcas o grupos de los SKU; si no está, se agrega escribiéndolo. */
class CampoCatalogo extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->searchable()
            ->searchDebounce(300)
            ->options(fn (): array => Catalogo::opciones($this->getName()))
            ->getSearchResultsUsing(fn (string $search): array => Catalogo::buscar($this->getName(), $search))
            ->getOptionLabelUsing(fn (?string $value): ?string => Catalogo::nombre($this->getName(), $value))
            ->dehydrateStateUsing(fn (?string $state): ?string => Catalogo::normalizar($this->getName(), $state))
            ->placeholder('Elija o escriba')
            ->searchPrompt('Escriba para buscar o agregar')
            ->noOptionsMessage('Todavía no hay ninguna: escríbala para agregarla');
    }
}
