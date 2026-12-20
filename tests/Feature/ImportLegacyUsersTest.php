<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportLegacyUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        config(['database.connections.legacy' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('usuarios', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('nombre')->nullable();
            $table->string('email')->nullable();
            $table->string('celular')->nullable();
            $table->integer('tipo_usuario_id')->nullable();
            $table->integer('status_usuario_id')->nullable();
            $table->integer('tipo_u_empresa_id')->nullable();
            $table->string('old_password')->nullable();
        });

        DB::connection('legacy')->table('usuarios')->insert([
            ['id' => 10, 'nombre' => 'Local Centro', 'email' => ' Centro@Ejemplo.com ', 'celular' => '0999999999', 'tipo_usuario_id' => 1, 'status_usuario_id' => 1, 'tipo_u_empresa_id' => null, 'old_password' => 'clave123'],
            ['id' => 11, 'nombre' => 'Asesor', 'email' => 'asesor@ejemplo.com', 'celular' => null, 'tipo_usuario_id' => 2, 'status_usuario_id' => 1, 'tipo_u_empresa_id' => 3, 'old_password' => 'asesor1'],
            ['id' => 12, 'nombre' => 'Jefe', 'email' => 'jefe@ejemplo.com', 'celular' => null, 'tipo_usuario_id' => 3, 'status_usuario_id' => 1, 'tipo_u_empresa_id' => null, 'old_password' => 'jefe1'],
            ['id' => 13, 'nombre' => 'Local Cerrado', 'email' => 'cerrado@ejemplo.com', 'celular' => null, 'tipo_usuario_id' => 1, 'status_usuario_id' => 4, 'tipo_u_empresa_id' => null, 'old_password' => 'x'],
            ['id' => 14, 'nombre' => 'Repetido', 'email' => 'centro@ejemplo.com', 'celular' => null, 'tipo_usuario_id' => 1, 'status_usuario_id' => 1, 'tipo_u_empresa_id' => null, 'old_password' => 'y'],
            ['id' => 15, 'nombre' => 'Sin correo', 'email' => '', 'celular' => null, 'tipo_usuario_id' => 1, 'status_usuario_id' => 1, 'tipo_u_empresa_id' => null, 'old_password' => 'z'],
            ['id' => 16, 'nombre' => 'Bodega', 'email' => 'bodega@ejemplo.com', 'celular' => null, 'tipo_usuario_id' => 2, 'status_usuario_id' => 1, 'tipo_u_empresa_id' => 99, 'old_password' => ''],
        ]);
    }

    public function test_imports_users_with_hashed_passwords_types_and_roles(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertSame(5, User::count());

        $cliente = User::where('legacy_id', 10)->firstOrFail();
        $this->assertSame('centro@ejemplo.com', $cliente->email);
        $this->assertSame(UserType::Cliente, $cliente->type);
        $this->assertNotSame('clave123', $cliente->password);
        $this->assertTrue(Hash::check('clave123', $cliente->password));
        $this->assertTrue($cliente->hasRole('cliente'));
        $this->assertTrue($cliente->is_active);

        $this->assertTrue(User::where('legacy_id', 11)->firstOrFail()->hasRole('comercial'));
        $this->assertTrue(User::where('legacy_id', 12)->firstOrFail()->hasRole('administrador'));
        $this->assertFalse(User::where('legacy_id', 13)->firstOrFail()->is_active);

        $sinRol = User::where('legacy_id', 16)->firstOrFail();
        $this->assertCount(0, $sinRol->roles);
        $this->assertFalse(Hash::check('', $sinRol->password));

        $this->assertNull(User::where('legacy_id', 14)->first());
        $this->assertNull(User::where('legacy_id', 15)->first());
    }

    public function test_is_idempotent(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertSame(5, User::count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('legacy:importar-usuarios', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
    }

    public function test_imported_client_can_log_in_with_old_password(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertTrue(auth()->attempt(['email' => 'centro@ejemplo.com', 'password' => 'clave123']));
    }
}
