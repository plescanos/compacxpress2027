<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // Superusuario inicial. Configure ADMIN_EMAIL / ADMIN_PASSWORD en .env;
        // si no hay contraseña se genera una aleatoria y se muestra una sola vez.
        $email = env('ADMIN_EMAIL', 'admin@compacextranet.com');

        if (! User::where('email', $email)->exists()) {
            $password = env('ADMIN_PASSWORD') ?: Str::password(16);

            $admin = User::create([
                'name' => 'Superusuario',
                'email' => $email,
                'password' => $password,
                'tipo_usuario' => UserType::Superusuario,
                'status' => UserStatus::Activo,
            ]);
            $admin->assignRole(Access::ROLE_SUPERUSUARIO);

            if (! env('ADMIN_PASSWORD')) {
                $this->command?->warn("Superusuario creado: {$email} / {$password}");
            }
        }
    }
}
