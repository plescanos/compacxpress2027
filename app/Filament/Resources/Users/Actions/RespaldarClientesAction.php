<?php

namespace App\Filament\Resources\Users\Actions;

use App\Enums\AccionClientes;
use App\Models\RegistroClientes;
use App\Models\User;
use App\Support\RespaldoClientes;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descarga todos los clientes en Excel o CSV y anota quién lo hizo. */
class RespaldarClientesAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'respaldarClientes';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Respaldar base de datos de clientes')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()->can('respaldarClientes', User::class))
            ->modalHeading('Respaldar base de datos de clientes')
            ->modalDescription('Se descargará un archivo con todos los clientes, activos e inactivos, sin sus contraseñas. Quedará registrado su nombre, su cargo, la fecha y la hora.')
            ->modalSubmitActionLabel('Descargar')
            ->schema([
                Radio::make('formato')
                    ->label('Formato')
                    ->options(['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV (.csv)'])
                    ->descriptions([
                        'xlsx' => 'Recomendado si lo va a modificar y volver a subir.',
                        'csv' => 'Para otros programas. Si lo abre y guarda con Excel, puede dañar el RUC y los teléfonos.',
                    ])
                    ->default('xlsx')
                    ->required(),
            ])
            ->action(fn (array $data): BinaryFileResponse => self::descargar($data['formato']));
    }

    private static function descargar(string $formato): BinaryFileResponse
    {
        set_time_limit(300);

        $ruta = tempnam(sys_get_temp_dir(), 'clientes');
        $archivo = 'clientes-'.now()->format('Y-m-d-His').".{$formato}";
        $cantidad = RespaldoClientes::guardar($ruta, $formato);

        // Antes de entregarlo: sin registro no hay descarga.
        RegistroClientes::anotar(auth()->user(), AccionClientes::Respaldo, $archivo, $cantidad);

        return response()->download($ruta, $archivo)->deleteFileAfterSend();
    }
}
