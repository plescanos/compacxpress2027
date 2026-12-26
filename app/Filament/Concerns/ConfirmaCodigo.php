<?php

namespace App\Filament\Concerns;

use App\Filament\Forms\CampoCodigo;
use Filament\Actions\Action;

/**
 * Para las páginas de edición que usan CampoCodigo y SavesAndCloses: si el nombre o el tipo cambiaron
 * y no se eligió qué hacer con el código, lo pregunta antes de guardar.
 */
trait ConfirmaCodigo
{
    /** Letras del código sugerido que se decidió no usar; si la sugerencia cambia, se vuelve a preguntar. */
    public ?string $codigoRechazado = null;

    protected function beforeSave(): void
    {
        if (! CampoCodigo::de($this)?->esperaDecision()) {
            return;
        }

        $this->mountAction('decidirCodigo', ['cerrar' => $this->closeAfterSave]);
        $this->closeAfterSave = false;
        $this->halt();
    }

    public function decidirCodigoAction(): Action
    {
        return Action::make('decidirCodigo')
            ->requiresConfirmation()
            ->modalHeading('Antes de guardar: ¿qué código debe quedar?')
            ->modalDescription(fn (): ?string => CampoCodigo::de($this)?->explicacion())
            ->modalSubmitActionLabel(fn (): string => 'Cambiar a '.CampoCodigo::de($this)?->sugerencia())
            ->modalCancelActionLabel('Seguir editando')
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('mantenerCodigoYGuardar', arguments: ['mantener' => true])
                    ->label('Mantener '.CampoCodigo::de($this)?->getState())
                    ->color('gray'),
            ])
            ->action(function (array $arguments): void {
                $campo = CampoCodigo::de($this);

                ($arguments['mantener'] ?? false) ? $campo?->mantener() : $campo?->usarSugerencia();

                ($arguments['cerrar'] ?? false) ? $this->saveAndClose() : $this->save();
            });
    }
}
