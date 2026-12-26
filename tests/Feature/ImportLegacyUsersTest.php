<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\UserStatus;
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

    private string $hashExistente;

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

        Schema::connection('legacy')->create('ciudad', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('nombre_ciudad');
        });
        DB::connection('legacy')->table('ciudad')->insert([['id' => 1, 'nombre_ciudad' => 'GUAYAQUIL'], ['id' => 2, 'nombre_ciudad' => 'Durán']]);

        Schema::connection('legacy')->create('usuarios', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('nombre')->nullable();
            $table->string('password', 500)->nullable();
            $table->string('old_password')->nullable();
            $table->string('email')->nullable();
            $table->string('celular')->nullable();
            $table->integer('tipo_usuario_id')->nullable();
            $table->integer('status_usuario_id')->nullable();
            $table->integer('tipo_u_empresa_id')->nullable();
            $table->integer('ciudad_id')->nullable();
            $table->integer('tipo_cliente_id')->nullable();
            $table->string('tipo_usuario', 50)->nullable();
            $table->string('tipo_cliente', 50)->nullable();
            $table->string('rol_empresa', 50)->nullable();
            $table->string('status', 50)->nullable();
        });

        $base = ['password' => null, 'old_password' => null, 'celular' => null, 'tipo_usuario_id' => null, 'status_usuario_id' => null,
            'tipo_u_empresa_id' => null, 'ciudad_id' => null, 'tipo_cliente_id' => null, 'tipo_usuario' => null, 'tipo_cliente' => null, 'rol_empresa' => null, 'status' => null];

        $this->hashExistente = Hash::make('clave-de-jetstream');

        DB::connection('legacy')->table('usuarios')->insert(array_map(fn ($r) => $r + $base, [
            // Columnas de texto nuevas + hash ya existente.
            ['id' => 10, 'nombre' => 'Local Centro', 'email' => ' Centro@Ejemplo.com ', 'password' => $this->hashExistente, 'old_password' => 'clave', 'tipo_usuario' => 'Cliente', 'tipo_cliente' => 'Corportativo', 'rol_empresa' => 'facturacion', 'status' => 'Activo', 'ciudad_id' => 1],
            ['id' => 11, 'nombre' => 'Asesora', 'email' => 'asesor@ejemplo.com', 'old_password' => 'asesor1', 'tipo_usuario' => 'empresa', 'rol_empresa' => 'Asesor', 'status' => 'activo', 'ciudad_id' => 2],
            ['id' => 12, 'nombre' => 'Jefe', 'email' => 'jefe@ejemplo.com', 'old_password' => 'jefe1', 'tipo_usuario' => 'superusuario', 'rol_empresa' => 'gerente', 'status' => 'activo'],
            ['id' => 13, 'nombre' => 'Local Cerrado', 'email' => 'cerrado@ejemplo.com', 'old_password' => 'x', 'tipo_usuario' => 'cliente', 'status' => 'inactivo', 'tipo_cliente_id' => 1],
            // Sin texto: se usan los ids antiguos como respaldo.
            ['id' => 17, 'nombre' => 'Viejo', 'email' => 'viejo@ejemplo.com', 'old_password' => 'viejo1', 'tipo_usuario_id' => 2, 'status_usuario_id' => 4, 'tipo_u_empresa_id' => 3],
            // Omitidos.
            ['id' => 14, 'nombre' => 'Repetido', 'email' => 'centro@ejemplo.com', 'old_password' => 'y', 'tipo_usuario' => 'cliente'],
            ['id' => 15, 'nombre' => 'Sin correo', 'email' => '', 'old_password' => 'z', 'tipo_usuario' => 'cliente'],
            // Rol que no existe y sin clave.
            ['id' => 16, 'nombre' => 'Bodega', 'email' => 'bodega@ejemplo.com', 'old_password' => '', 'tipo_usuario' => 'empresa', 'rol_empresa' => 'Bodega Norte', 'status' => 'activo'],
        ]));
    }

    public function test_imports_users_with_text_columns_passwords_and_roles(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertSame(6, User::count());

        $cliente = User::where('legacy_id', 10)->firstOrFail();
        $this->assertSame('centro@ejemplo.com', $cliente->email);
        $this->assertSame(UserType::Cliente, $cliente->tipo_usuario);
        $this->assertSame(UserStatus::Activo, $cliente->status);
        $this->assertSame(ClientType::Corporativo, $cliente->tipo_cliente);
        $this->assertSame('Guayaquil', $cliente->ciudad);
        $this->assertSame($this->hashExistente, $cliente->password, 'el hash existente se copia sin recifrar');
        $this->assertTrue(Hash::check('clave-de-jetstream', $cliente->password));
        $this->assertTrue($cliente->hasRole('cliente'));
        $this->assertFalse($cliente->hasRole('facturacion'));

        $asesora = User::where('legacy_id', 11)->firstOrFail();
        $this->assertTrue($asesora->hasRole('asesor'));
        $this->assertTrue(Hash::check('asesor1', $asesora->password));
        $this->assertSame('Durán', $asesora->ciudad);
        $this->assertSame('duran', $asesora->ciudad_slug);
        $this->assertSame('COAS-001', $asesora->codigo);
        $this->assertNull($cliente->codigo);

        $jefe = User::where('legacy_id', 12)->firstOrFail();
        $this->assertSame(UserType::Superusuario, $jefe->tipo_usuario);
        $this->assertTrue($jefe->hasRole('gerente'));
        $cerrado = User::where('legacy_id', 13)->firstOrFail();
        $this->assertSame(UserStatus::Inactivo, $cerrado->status);
        $this->assertSame(ClientType::Hotelero, $cerrado->tipo_cliente, 'sin texto se usa tipo_cliente_id');

        $viejo = User::where('legacy_id', 17)->firstOrFail();
        $this->assertSame(UserType::Empresa, $viejo->tipo_usuario);
        $this->assertSame(UserStatus::Inactivo, $viejo->status);
        $this->assertTrue($viejo->hasRole('asesor'));

        $bodega = User::where('legacy_id', 16)->firstOrFail();
        $this->assertTrue($bodega->hasRole('bodega_norte'));
        $this->assertFalse(Hash::check('', $bodega->password));

        $this->assertNull(User::where('legacy_id', 14)->first());
        $this->assertNull(User::where('legacy_id', 15)->first());
    }

    public function test_is_idempotent(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertSame(6, User::count());
    }

    public function test_importing_again_keeps_roles_changed_in_admin(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();
        $asesora = User::role('asesor')->firstOrFail();
        $asesora->syncRoles(['facturacion', 'despacho']);

        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['facturacion', 'despacho'], $asesora->fresh()->getRoleNames()->all());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('legacy:importar-usuarios', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
    }

    public function test_imported_client_can_log_in_with_old_password(): void
    {
        $this->artisan('legacy:importar-usuarios')->assertSuccessful();

        $this->assertTrue(auth()->attempt(['email' => 'centro@ejemplo.com', 'password' => 'clave-de-jetstream']));
        auth()->logout();
        $this->assertTrue(auth()->attempt(['email' => 'asesor@ejemplo.com', 'password' => 'asesor1']));
    }
}
