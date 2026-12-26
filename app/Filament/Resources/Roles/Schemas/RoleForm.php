<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Models\Role;
use App\Support\Access;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Datos del rol')
                    ->columns(2)
                    ->schema([
                        TextInput::make('etiqueta')
                            ->label('Nombre')
                            ->placeholder('Ej.: Contabilidad')
                            ->required()
                            ->maxLength(100)
                            ->rule(fn (?Role $record): Closure => self::nombreDisponible($record))
                            ->helperText(fn (?Role $record): ?string => $record ? "Nombre interno: {$record->name} (no cambia)." : null),
                        TextInput::make('descripcion')
                            ->label('Descripción')
                            ->maxLength(255),
                    ]),
                Text::make('Si marca una acción de un módulo, al guardar se agrega sola la de "Ver": sin ella no se puede abrir la pantalla.'),
                Actions::make([
                    Action::make('seleccionarTodosLosPermisos')
                        ->label('Seleccionar todos los permisos')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(fn (Set $set) => self::marcar($set, true)),
                    Action::make('quitarTodosLosPermisos')
                        ->label('Quitar todos')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('gray')
                        ->action(fn (Set $set) => self::marcar($set, false)),
                ]),
                ...self::permisos(),
            ]);
    }

    /**
     * Une los permisos marcados en cada grupo del formulario.
     *
     * @param  array<string, list<string>>  $grupos
     * @return list<string>
     */
    public static function permisosMarcados(array $grupos): array
    {
        return Access::conPermisosDeVer(array_values(Arr::flatten($grupos)));
    }

    /**
     * Reparte los permisos del rol entre los grupos del formulario.
     *
     * @return array<string, list<string>>
     */
    public static function permisosPorGrupo(Role $role): array
    {
        $actuales = $role->permissions()->pluck('name')->all();

        return array_map(
            fn (array $grupo): array => array_values(array_intersect($grupo['permisos'], $actuales)),
            Access::GROUPS,
        );
    }

    /** Marca o desmarca los permisos de todos los grupos; no se guarda hasta pulsar Guardar. */
    private static function marcar(Set $set, bool $marcados): void
    {
        foreach (Access::GROUPS as $clave => $grupo) {
            $set("permisos.{$clave}", $marcados ? $grupo['permisos'] : []);
        }
    }

    /** @return list<Section> */
    private static function permisos(): array
    {
        return collect(Access::GROUPS)
            ->map(fn (array $grupo, string $clave): Section => Section::make($grupo['titulo'])
                ->description($grupo['disponible'] ? null : 'Este módulo aún no está construido: lo que marque se guarda y se aplicará cuando exista.')
                ->schema([
                    CheckboxList::make("permisos.{$clave}")
                        ->hiddenLabel()
                        ->options(Arr::only(Access::PERMISSIONS, $grupo['permisos']))
                        ->columns(2)
                        ->bulkToggleable(),
                ]))
            ->values()
            ->all();
    }

    /** Evita dos roles con el mismo nombre visible o interno ("Facturación" y "facturacion"). */
    private static function nombreDisponible(?Role $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $interno = Role::nombreInterno((string) $value);

            if ($interno === '') {
                $fail('El nombre debe tener letras o números.');

                return;
            }

            $repetido = Role::query()
                ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                ->get(['name', 'etiqueta'])
                ->contains(fn (Role $role): bool => in_array($interno, [$role->name, Role::nombreInterno((string) $role->etiqueta)], true));

            if ($repetido) {
                $fail('Ya existe un rol con ese nombre.');
            }
        };
    }
}
