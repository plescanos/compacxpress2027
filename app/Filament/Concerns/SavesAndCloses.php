<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;

/**
 * Botones estándar de las pantallas de edición, para que todos los módulos se comporten igual:
 *
 * - "Guardar y cerrar" (principal): guarda y vuelve a la lista.
 * - "Guardar": guarda y se queda en la pantalla.
 * - "Regresar": vuelve a la lista sin guardar.
 *
 * Usar en páginas que extienden Filament\Resources\Pages\EditRecord.
 */
trait SavesAndCloses
{
    public bool $closeAfterSave = false;

    public function saveAndClose(): void
    {
        $this->closeAfterSave = true;

        $this->save();
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('saveAndClose')
                ->label('Guardar y cerrar')
                ->action('saveAndClose')
                ->keyBindings(['mod+shift+s']),
            $this->getSaveFormAction()
                ->label('Guardar')
                ->color('gray'),
            Action::make('back')
                ->label('Regresar')
                ->color('gray')
                ->url($this->getResourceUrl()),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->closeAfterSave ? $this->getResourceUrl() : null;
    }
}
