<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Concerns\SavesAndCloses;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    use SavesAndCloses;

    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->hidden(fn (Role $record): bool => $record->isSystem())
                ->authorizationTooltip(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['permisos'] = RoleForm::permisosPorGrupo($this->getRecord());

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update([
            'etiqueta' => $data['etiqueta'],
            'descripcion' => $data['descripcion'] ?? null,
        ]);

        return $record->syncPermissions(RoleForm::permisosMarcados($data['permisos'] ?? []));
    }

    /** Muestra en pantalla los permisos "Ver" agregados al guardar. */
    protected function afterSave(): void
    {
        $this->data['permisos'] = RoleForm::permisosPorGrupo($this->getRecord());
    }
}
