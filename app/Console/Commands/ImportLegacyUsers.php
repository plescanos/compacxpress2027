<?php

namespace App\Console\Commands;

use App\Enums\UserType;
use App\Models\User;
use App\Support\Access;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Importa la tabla `usuarios` del extranet antiguo.
 *
 * - Las contraseñas antiguas estaban en texto plano (`old_password`): aquí se guardan
 *   cifradas con bcrypt, así los usuarios entran con la misma clave de siempre.
 * - Es idempotente: vuelve a ejecutarse sin duplicar (se empareja por legacy_id).
 * - Nunca escribe en la base antigua.
 */
class ImportLegacyUsers extends Command
{
    protected $signature = 'legacy:importar-usuarios
        {--dry-run : Muestra lo que haría sin guardar nada}
        {--connection=legacy : Conexión de la base antigua}';

    protected $description = 'Importa los usuarios del extranet antiguo con contraseñas cifradas';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $inactive = config('legacy.inactive_status_ids', [4]);
        $departmentRoles = config('legacy.department_roles', []);

        $stats = ['creados' => 0, 'actualizados' => 0, 'omitidos' => 0, 'sin_clave' => 0, 'sin_rol' => 0];
        $problems = [];
        $seenEmails = [];

        $rows = DB::connection($this->option('connection'))
            ->table('usuarios')
            ->select(['id', 'nombre', 'email', 'celular', 'tipo_usuario_id', 'status_usuario_id', 'tipo_u_empresa_id', 'old_password'])
            ->orderBy('id')
            ->cursor();

        foreach ($rows as $row) {
            $email = Str::lower(trim((string) $row->email));
            $type = UserType::tryFrom((int) $row->tipo_usuario_id);

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $problems[] = [$row->id, $row->nombre, 'correo vacío o inválido'];
                $stats['omitidos']++;

                continue;
            }

            if (isset($seenEmails[$email])) {
                $problems[] = [$row->id, $row->nombre, "correo repetido (ya usado por id {$seenEmails[$email]})"];
                $stats['omitidos']++;

                continue;
            }
            $seenEmails[$email] = $row->id;

            if ($type === null) {
                $problems[] = [$row->id, $row->nombre, "tipo_usuario_id desconocido ({$row->tipo_usuario_id})"];
                $stats['omitidos']++;

                continue;
            }

            $plain = (string) $row->old_password;
            if (trim($plain) === '') {
                // Sin clave: se asigna una aleatoria; el usuario debe usar "olvidé mi contraseña".
                $plain = Str::password(24);
                $stats['sin_clave']++;
                $problems[] = [$row->id, $row->nombre, 'sin contraseña: deberá restablecerla'];
            }

            $role = match ($type) {
                UserType::Administrador => Access::ROLE_ADMIN,
                UserType::Cliente => Access::ROLE_CLIENTE,
                UserType::Colaborador => $departmentRoles[(int) $row->tipo_u_empresa_id] ?? null,
            };

            if ($role === null) {
                $stats['sin_rol']++;
                $problems[] = [$row->id, $row->nombre, "colaborador sin rol (departamento {$row->tipo_u_empresa_id})"];
            }

            $user = User::where('legacy_id', $row->id)->first()
                ?? User::where('email', $email)->first();
            $stats[$user ? 'actualizados' : 'creados']++;

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($user, $row, $email, $type, $inactive, $plain, $role) {
                $user ??= new User;
                $user->forceFill([
                    'legacy_id' => $row->id,
                    'name' => trim((string) $row->nombre) ?: $email,
                    'email' => $email,
                    'phone' => $row->celular ? Str::limit(trim((string) $row->celular), 30, '') : null,
                    'type' => $type,
                    'is_active' => ! in_array((int) $row->status_usuario_id, $inactive, true),
                    'password' => Hash::make($plain),
                ])->save();

                if ($role !== null) {
                    $user->syncRoles([$role]);
                }
            });
        }

        $this->table(['Resultado', 'Cantidad'], collect($stats)->map(fn ($v, $k) => [$k, $v])->values()->all());

        if ($problems !== []) {
            $this->warn('Revisar:');
            $this->table(['id antiguo', 'nombre', 'motivo'], $problems);
        }

        if ($dryRun) {
            $this->info('Simulación: no se guardó nada.');
        }

        return self::SUCCESS;
    }
}
