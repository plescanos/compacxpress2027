<?php

namespace App\Console\Commands;

use App\Enums\UserType;
use App\Models\User;
use App\Support\CodigoCliente;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Completa los datos comerciales de los clientes desde la tabla `usuarios` del extranet antiguo.
 *
 * - Se ejecuta después de legacy:importar-usuarios: empareja por legacy_id.
 * - Es repetible y nunca escribe en la base antigua. Al repetirla, los datos antiguos
 *   reemplazan a los del sistema nuevo, salvo los de crédito, que allá no existen.
 */
class ImportLegacyClientes extends Command
{
    protected $signature = 'legacy:importar-clientes
        {--dry-run : Muestra lo que haría sin guardar nada}
        {--connection=legacy : Conexión de la base antigua}';

    protected $description = 'Importa los datos comerciales de los clientes del extranet antiguo';

    /** @var list<array{0: mixed, 1: mixed, 2: string}> */
    private array $problems = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $usuarios = User::query()->whereNotNull('legacy_id')->with('cliente')->get()->keyBy('legacy_id');

        if ($usuarios->isEmpty()) {
            $this->error('Primero importe los usuarios: php artisan legacy:importar-usuarios');

            return self::FAILURE;
        }

        $stats = ['importados' => 0, 'sin_asesor' => 0, 'codigo_sin_formato' => 0];
        $codigos = [];

        foreach (DB::connection($this->option('connection'))->table('usuarios')->orderBy('id')->cursor() as $row) {
            $user = $usuarios->get($row->id);

            if ($user === null) {
                if (Str::slug((string) ($row->tipo_usuario ?? '')) === 'cliente' || (blank($row->tipo_usuario ?? null) && (int) ($row->tipo_usuario_id ?? 0) === 1)) {
                    $this->problem($row, 'no está entre los usuarios importados: cliente omitido');
                }

                continue;
            }
            if ($user->tipo_usuario !== UserType::Cliente) {
                continue;
            }

            $asesorId = $this->asesor($row, $usuarios->get($row->asesor_id ?? null));
            $datos = [
                'codigo' => $this->texto($row, 'codigo_cliente', 45),
                'nombre_comercial' => $this->texto($row, 'nombre_comercial_c', 255),
                'ruc' => $this->texto($row, 'ruc_c', 45),
                'direccion' => $this->texto($row, 'direccion_c'),
                'telefono' => $this->texto($row, 'telefono_c', 45),
                'referencia' => $this->texto($row, 'referencia', 200),
                'notas' => $this->texto($row, 'notas_c'),
                'asesor_id' => $asesorId,
                'orden_minima' => $this->numero($row, 'orden_minima'),
                'cupo_mensual' => $this->numero($row, 'orden_max') ?: null, // en el sistema antiguo, 0 es sin cupo
                'flete_por_kilo' => $this->numero($row, 'flete_por_kilo'),
            ];

            $stats['importados']++;
            $stats['sin_asesor'] += $asesorId === null ? 1 : 0;

            if ($datos['nombre_comercial'] === null) {
                $this->problem($row, 'sin nombre comercial: se muestra el nombre del usuario');
            }
            if ($datos['codigo'] !== null) {
                $clave = CodigoCliente::formatear($datos['codigo']);
                $stats['codigo_sin_formato'] += CodigoCliente::esValido(CodigoCliente::normalizar($datos['codigo'])) ? 0 : 1;
                if (isset($codigos[$clave])) {
                    $this->problem($row, "código \"{$datos['codigo']}\" repetido (también en id {$codigos[$clave]})");
                }
                $codigos[$clave] ??= $row->id;
            }

            if (! $dryRun) {
                ($user->cliente ?? $user->cliente()->make())->fill($datos)->save();
            }
        }

        $this->table(['Resultado', 'Cantidad'], collect($stats)->map(fn (int $v, string $k): array => [$k, $v])->values()->all());
        if ($this->problems !== []) {
            $this->warn('Revisar:');
            $this->table(['id antiguo', 'nombre', 'motivo'], $this->problems);
        }
        if ($dryRun) {
            $this->info('Simulación: no se guardó nada.');
        }

        return self::SUCCESS;
    }

    /** Id nuevo del asesor. El valor por defecto de la tabla antigua no cuenta como asignación. */
    private function asesor(object $row, ?User $asesor): ?int
    {
        $legacyId = (int) ($row->asesor_id ?? 0);

        if ($legacyId === 0 || $legacyId === config('legacy.asesor_id_por_defecto')) {
            return null;
        }
        if ($asesor === null || $asesor->tipo_usuario === UserType::Cliente) {
            $this->problem($row, "asesor_id {$legacyId} no es un usuario de empresa importado: queda sin asesor");

            return null;
        }

        return $asesor->id;
    }

    private function texto(object $row, string $columna, ?int $maximo = null): ?string
    {
        $valor = trim((string) ($row->{$columna} ?? ''));

        if ($maximo !== null && mb_strlen($valor) > $maximo) {
            $this->problem($row, "{$columna} tiene más de {$maximo} caracteres: se recorta");
            $valor = mb_substr($valor, 0, $maximo);
        }

        return $valor === '' ? null : $valor;
    }

    private function numero(object $row, string $columna): int|float|null
    {
        $valor = $row->{$columna} ?? null;

        if ($valor === null || $valor === '') {
            return null;
        }
        if (! is_numeric($valor) || $valor < 0) {
            $this->problem($row, "{$columna} no válido ({$valor}): queda vacío");

            return null;
        }

        return $valor + 0;
    }

    private function problem(object $row, string $reason): void
    {
        $this->problems[] = [$row->id, $row->nombre ?? '', $reason];
    }
}
