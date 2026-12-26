<?php

namespace App\Filament\Forms;

use Filament\Schemas\Components\Callout;

/**
 * Aviso destacado para guiar a la persona en el momento: qué pasó, qué significa y qué puede hacer.
 * Es la ayuda para lo que pide una decisión; lo informativo va en el texto de ayuda del campo.
 *
 *     Aviso::make('Qué pasó')
 *         ->description('Qué significa y qué conviene hacer.')
 *         ->visible(fn (Get $get): bool => ...)
 *         ->actions([Action::make(...), Action::make(...)->color('gray')])
 */
class Aviso extends Callout
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->warning()
            ->columnSpanFull()
            // Se anuncia también a los lectores de pantalla cuando aparece.
            ->extraAttributes(['role' => 'alert']);
    }
}
