<?php

namespace App\Console\Commands;

use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use App\Support\Codigo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Importa la tabla `usuarios` de la base actual del extranet.
 *
 * - Contraseña: usa la columna `password` si ya está cifrada; si no, cifra `old_password`
 *   (texto plano). Así cada usuario entra con su clave de siempre.
 * - Tipo, estado, tipo de cliente y rol se leen de las columnas de texto
 *   (tipo_usuario, status, tipo_cliente, rol_empresa); los ids viejos son solo respaldo.
 * - Al personal sin código se le asigna uno (COAT-001); el de los clientes lo trae legacy:importar-clientes.
 * - La ciudad se copia como texto (desde la tabla `ciudad` por ciudad_id).
 * - Es idempotente (empareja por legacy_id o correo) y nunca escribe en la base antigua.
 */
class ImportLegacyUsers extends Command
{
    protected $signature = 'legacy:importar-usuarios
        {--dry-run : Muestra lo que haría sin guardar nada}
        {--connection=legacy : Conexión de la base antigua}';

    protected $description = 'Importa los usuarios del extranet antiguo conservando sus contraseñas';

    /** @var array<string, int> */
    private array $stats = ['creados' => 0, 'actualizados' => 0, 'omitidos' => 0, 'clave_cifrada' => 0, 'clave_texto' => 0, 'sin_clave' => 0, 'sin_rol' => 0];

    /** @var list<array{0: mixed, 1: mixed, 2: string}> */
    private array $problems = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $legacy = DB::connection($this->option('connection'));
        $columns = Schema::connection($this->option('connection'))->getColumnListing('usuarios');
        $has = fn (string $c): bool => in_array($c, $columns, true);

        $query = $legacy->table('usuarios as u')->select('u.*')->orderBy('u.id');
        if ($has('ciudad_id') && Schema::connection($this->option('connection'))->hasTable('ciudad')) {
            $query->leftJoin('ciudad as c', 'c.id', '=', 'u.ciudad_id')->addSelect('c.nombre_ciudad as ciudad_nombre');
        }

        $seenEmails = [];

        foreach ($query->cursor() as $row) {
            $email = Str::lower(trim((string) $row->email));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->problem($row, 'correo vacío o inválido', skip: true);

                continue;
            }
            if (isset($seenEmails[$email])) {
                $this->problem($row, "correo repetido (ya usado por id {$seenEmails[$email]})", skip: true);

                continue;
            }
            $seenEmails[$email] = $row->id;

            $type = $this->tipoUsuario($row);
            if ($type === null) {
                $this->problem($row, 'tipo de usuario desconocido ('.($row->tipo_usuario ?? $row->tipo_usuario_id ?? 'vacío').')', skip: true);

                continue;
            }

            [$hash, $plain] = $this->password($row);
            $role = $this->rol($row, $type);
            if ($role === null) {
                $this->stats['sin_rol']++;
                $this->problem($row, 'usuario de empresa sin rol');
            }

            $user = User::where('legacy_id', $row->id)->first() ?? User::where('email', $email)->first();
            $this->stats[$user ? 'actualizados' : 'creados']++;

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($user, $row, $email, $type, $hash, $plain, $role) {
                $user ??= new User;
                $user->forceFill([
                    'legacy_id' => $row->id,
                    'name' => trim((string) $row->nombre) ?: $email,
                    'email' => $email,
                    'phone' => filled($row->celular ?? null) ? Str::limit(trim((string) $row->celular), 30, '') : null,
                    'tipo_usuario' => $type,
                    'tipo_cliente' => $type === UserType::Cliente ? $this->tipoCliente($row) : null,
                    'status' => $this->status($row),
                    'ciudad' => $row->ciudad_nombre ?? null,
                ]);
                if ($plain !== null) {
                    $user->password = $plain; // el cast 'hashed' la cifra
                } elseif (! $user->exists) {
                    $user->password = Str::password(24); // se reemplaza abajo por el hash original
                }
                if ($type !== UserType::Cliente) {
                    $user->codigo ??= Codigo::paraColaborador($user->name);
                }
                $user->save();

                if ($hash !== null) {
                    // Hash ya existente: se copia tal cual, sin volver a cifrarlo.
                    DB::table('users')->where('id', $user->id)->update(['password' => $hash]);
                }

                // Si el usuario ya tiene roles se respetan: pudieron cambiarse en /admin.
                if ($role !== null && $user->roles()->doesntExist()) {
                    Role::findOrCreate($role, 'web');
                    $user->syncRoles([$role]);
                }
            });
        }

        $this->table(['Resultado', 'Cantidad'], collect($this->stats)->map(fn ($v, $k) => [$k, $v])->values()->all());
        if ($this->problems !== []) {
            $this->warn('Revisar:');
            $this->table(['id antiguo', 'nombre', 'motivo'], $this->problems);
        }
        if ($dryRun) {
            $this->info('Simulación: no se guardó nada.');
        }

        return self::SUCCESS;
    }

    private function tipoUsuario(object $row): ?UserType
    {
        $texto = Str::slug((string) ($row->tipo_usuario ?? ''));
        $valor = $texto !== ''
            ? (config('legacy.tipo_usuario')[$texto] ?? $texto)
            : (config('legacy.tipo_usuario_id')[(int) ($row->tipo_usuario_id ?? 0)] ?? null);

        return $valor === null ? null : UserType::tryFrom($valor);
    }

    private function status(object $row): UserStatus
    {
        $texto = Str::slug((string) ($row->status ?? ''));

        if ($texto !== '') {
            return in_array($texto, config('legacy.status_activo'), true) ? UserStatus::Activo : UserStatus::Inactivo;
        }

        return in_array((int) ($row->status_usuario_id ?? 0), config('legacy.inactive_status_ids'), true)
            ? UserStatus::Inactivo
            : UserStatus::Activo;
    }

    private function rol(object $row, UserType $type): ?string
    {
        $texto = Str::slug((string) ($row->rol_empresa ?? ''), '_');

        if ($type === UserType::Cliente) {
            if ($texto !== '') {
                $this->problem($row, "cliente con rol_empresa \"{$texto}\": se ignora y queda como cliente");
            }

            return Access::ROLE_CLIENTE;
        }

        if ($texto !== '') {
            $rol = config('legacy.rol_empresa')[$texto] ?? $texto;
            if (! array_key_exists($rol, Access::ROLES) && Role::where('name', $rol)->doesntExist()) {
                $this->problem($row, "rol \"{$rol}\" no existe en el sistema nuevo: se crea sin permisos");
            }

            return $rol;
        }

        if ($type === UserType::Superusuario) {
            return Access::ROLE_SUPERUSUARIO;
        }

        return config('legacy.department_roles')[(int) ($row->tipo_u_empresa_id ?? 0)] ?? null;
    }

    /**
     * Tipo de cliente desde el texto `tipo_cliente`; si falta, desde `tipo_cliente_id`
     * (tabla antigua). Si ambos existen y no coinciden, gana el texto y se avisa.
     */
    private function tipoCliente(object $row): ?ClientType
    {
        $texto = Str::slug((string) ($row->tipo_cliente ?? ''), '_');
        $porTexto = $texto === '' ? null : (config('legacy.tipo_cliente')[$texto] ?? $texto);
        $porId = config('legacy.tipo_cliente_id')[(int) ($row->tipo_cliente_id ?? 0)] ?? null;

        if ($porTexto !== null && $porId !== null && $porTexto !== $porId) {
            $this->problem($row, "tipo_cliente \"{$porTexto}\" no coincide con tipo_cliente_id ({$porId}): se usa el texto");
        }

        $valor = $porTexto ?? $porId;
        if ($valor === null) {
            return null;
        }

        $tipo = ClientType::tryFrom($valor);
        if ($tipo === null) {
            $this->problem($row, "tipo de cliente desconocido \"{$valor}\": queda vacío");
        }

        return $tipo;
    }

    /** @return array{0: ?string, 1: ?string} [hash existente, clave en texto plano] */
    private function password(object $row): array
    {
        $hash = (string) ($row->password ?? '');
        if ($hash !== '' && Hash::isHashed($hash)) {
            $this->stats['clave_cifrada']++;

            return [$hash, null];
        }

        $plain = (string) ($row->old_password ?? '');
        if (trim($plain) !== '') {
            $this->stats['clave_texto']++;

            return [null, $plain];
        }

        $this->stats['sin_clave']++;
        $this->problem($row, 'sin contraseña: deberá restablecerla');

        return [null, Str::password(24)];
    }

    private function problem(object $row, string $reason, bool $skip = false): void
    {
        $this->problems[] = [$row->id, $row->nombre ?? '', $reason];
        if ($skip) {
            $this->stats['omitidos']++;
        }
    }
}
