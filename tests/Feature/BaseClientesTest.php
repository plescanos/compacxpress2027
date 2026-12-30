<?php

namespace Tests\Feature;

use App\Enums\AccionClientes;
use App\Enums\ClientType;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\ActualizarClientes;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\RegistroDeClientes;
use App\Models\Cliente;
use App\Models\RegistroClientes;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use App\Support\ActualizacionClientes;
use App\Support\LectorTabla;
use App\Support\RespaldoClientes;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BaseClientesTest extends TestCase
{
    use RefreshDatabase;

    private User $gerente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->gerente = $this->empleado('gerente', ['name' => 'Ana Torres']);
        $this->actingAs($this->gerente);
        Filament::setCurrentPanel('admin');
    }

    /** @param  array<string, mixed>  $datos */
    private function empleado(string $rol, array $datos = []): User
    {
        return User::factory()->empresa()->create($datos)->assignRole($rol);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $acceso
     */
    private function cliente(array $datos = [], array $acceso = []): Cliente
    {
        return Cliente::factory()->create([...$datos, 'user_id' => User::factory()->cliente()->create($acceso)->id]);
    }

    private function csv(string $texto): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cambios.csv', $texto);
    }

    private function aplicar(string $texto): ActualizacionClientes
    {
        $ruta = tempnam(sys_get_temp_dir(), 'prueba');
        file_put_contents($ruta, $texto);

        try {
            return ActualizacionClientes::ejecutar($ruta, $this->gerente, prueba: false);
        } finally {
            unlink($ruta);
        }
    }

    /** @return array<string, array{string}> */
    public static function formatos(): array
    {
        return ['excel' => ['xlsx'], 'csv' => ['csv']];
    }

    #[DataProvider('formatos')]
    public function test_a_backup_can_be_uploaded_again_without_changing_anything(string $formato): void
    {
        $this->cliente([
            'codigo' => 'CLHOCR-001', 'nombre_comercial' => '=Café "Ñandú"; Sur, S.A.', 'ruc' => '0912345678001', 'telefono' => '022345678',
            'notas' => "- Paga tarde\nLlamar antes", 'flete_por_kilo' => 1.5, 'limite_credito' => 1234.56, 'orden_minima' => 1500,
            'asesor_id' => $this->empleado('asesor')->id,
        ], ['phone' => '+593991234567', 'ciudad' => 'santo_domingo', 'tipo_cliente' => ClientType::Hotelero]);
        $this->cliente(['codigo' => null, 'ruc' => 'mal escrito'], ['status' => UserStatus::Inactivo]);
        $ruta = tempnam(sys_get_temp_dir(), 'prueba');

        $this->assertSame(2, RespaldoClientes::guardar($ruta, $formato));

        $fila = collect(LectorTabla::leer($ruta))->first();
        $this->assertSame('0912345678001', $fila['ruc']);
        $this->assertStringNotContainsString('password', implode(' ', array_keys($fila)));

        $resultado = ActualizacionClientes::ejecutar($ruta, $this->gerente, prueba: false);
        unlink($ruta);

        $this->assertSame([], $resultado->errores);
        $this->assertSame([], $resultado->cambios);
        $this->assertSame(2, $resultado->totales['sin_cambios']);
    }

    public function test_downloading_leaves_a_record_with_name_position_and_time(): void
    {
        $this->travelTo('2026-12-30 09:15:30');
        $this->cliente();
        $this->cliente();

        Livewire::test(ListUsers::class)
            ->assertActionVisible('respaldarClientes')
            ->callAction('respaldarClientes', ['formato' => 'xlsx'])
            ->assertFileDownloaded('clientes-2026-12-30-091530.xlsx');

        // Lo anotado no cambia aunque después cambien la persona o su cargo.
        $this->gerente->update(['name' => 'Otro nombre']);
        $this->gerente->syncRoles('asesor');

        $registro = RegistroClientes::sole();
        $this->assertSame(['Ana Torres', 'Gerente', AccionClientes::Respaldo, 2], [$registro->nombre, $registro->cargo, $registro->accion, $registro->clientes]);
        $this->assertSame('2026-12-30 09:15:30', $registro->created_at->format('Y-m-d H:i:s'));
    }

    public function test_reviews_without_saving_then_updates_and_leaves_a_record(): void
    {
        $uno = $this->cliente(['codigo' => 'CLFRJP-001', 'nombre_comercial' => 'Juan Pérez', 'telefono' => '022000000'], ['ciudad' => 'quito']);
        $otro = $this->cliente(['codigo' => 'CLFRMA-001', 'telefono' => '022111111']);

        $pagina = Livewire::test(ActualizarClientes::class)
            ->fillForm(['archivo' => $this->csv("codigo;telefono;ciudad;color\nCLFRJP-001;023333333;Ambato;rojo\nNADIE-001;1;;\n")])
            ->call('revisar')
            ->assertHasNoFormErrors()
            ->assertSee('Por actualizar: 1 cliente.')
            ->assertSee('023333333')
            ->assertSee('No hay ningún cliente con el código NADIE-001')
            ->assertSee('se ignoran: color');

        $this->assertSame('022000000', $uno->fresh()->telefono);
        $this->assertSame(0, RegistroClientes::count());

        $pagina->call('actualizar')->assertHasNoFormErrors()->assertNotified('Base de datos actualizada: 1 cliente');

        $this->assertSame(['023333333', 'ambato'], [$uno->fresh()->telefono, $uno->fresh()->user->ciudad]);
        $this->assertSame('022111111', $otro->fresh()->telefono);
        $registro = RegistroClientes::sole();
        $this->assertSame([AccionClientes::Actualizacion, 'cambios.csv', 1], [$registro->accion, $registro->archivo, $registro->clientes]);

        // Presionar otra vez no repite nada.
        $pagina->call('actualizar');
        $this->assertSame(1, RegistroClientes::count());
    }

    public function test_a_file_that_was_not_reviewed_cannot_be_saved(): void
    {
        $cliente = $this->cliente(['codigo' => 'CLFRJP-001', 'telefono' => '1']);

        Livewire::test(ActualizarClientes::class)
            ->fillForm(['archivo' => $this->csv("codigo,telefono\nCLFRJP-001,2\n")])
            ->call('actualizar')
            ->assertNotified('Revise el archivo antes de actualizar');

        $this->assertSame('1', $cliente->fresh()->telefono);
    }

    public function test_a_file_without_a_column_to_find_the_client_is_rejected(): void
    {
        Livewire::test(ActualizarClientes::class)
            ->fillForm(['archivo' => $this->csv("id,telefono\n1,2\n")])
            ->call('revisar')
            ->assertHasErrors('data.archivo');
    }

    public function test_updates_every_kind_of_column_and_keeps_what_comes_empty(): void
    {
        $asesor = $this->empleado('asesor', ['name' => 'Luis Vega']);
        $cliente = $this->cliente(['codigo' => 'CLFRJP-001', 'nombre_comercial' => 'Juan Pérez', 'direccion' => 'Calle 1'], ['tipo_cliente' => ClientType::Franquiciado]);

        $resultado = $this->aplicar("id_cliente;codigo;tipo_cliente;asesor;contacto;correo;estado;flete_por_kilo;cupo_mensual;direccion;ruc;celular\n"
            ."{$cliente->id};clfrjp 9;Hotelero;luis vega;Rosa;ROSA@example.com;Inactivo;0,15;$ 500;;912345678001;991234567\n");

        $this->assertSame([], $resultado->errores);
        $cliente->refresh();
        $this->assertSame(
            ['CLFRJP-9', $asesor->id, '0.150', 500, 'Calle 1', '0912345678001'],
            [$cliente->codigo, $cliente->asesor_id, $cliente->flete_por_kilo, $cliente->cupo_mensual, $cliente->direccion, $cliente->ruc],
        );
        $this->assertSame(
            [ClientType::Hotelero, 'Rosa', 'rosa@example.com', UserStatus::Inactivo, '0991234567'],
            [$cliente->user->tipo_cliente, $cliente->user->name, $cliente->user->email, $cliente->user->status, $cliente->user->phone],
        );
    }

    public function test_warns_when_the_code_no_longer_matches_the_client_type(): void
    {
        $this->cliente(['codigo' => 'CLFRJP-001', 'nombre_comercial' => 'Juan Pérez'], ['tipo_cliente' => ClientType::Franquiciado]);

        $resultado = $this->aplicar("codigo,tipo_cliente\nCLFRJP-001,mayorista\n");

        $this->assertStringContainsString('CLMAJP', $resultado->avisos[0][2]);
    }

    /** @return array<string, array{string, string, string}> */
    public static function datosNoValidos(): array
    {
        return [
            'tipo' => ['tipo_cliente', 'amigo', 'no es un tipo'],
            'estado' => ['estado', 'borrado', 'no es un estado'],
            'ruc' => ['ruc', '123', '13 dígitos'],
            'ruc de excel' => ['ruc', '9.12346E+11', 'Excel lo cambió'],
            'correo' => ['correo', 'nada', 'no es un correo'],
            'correo usado' => ['correo', 'usado@example.com', 'ya lo usa'],
            'codigo usado' => ['codigo', 'CLFRMA-001', 'ya existe'],
            'asesor' => ['asesor', 'Nadie', 'rol Asesor'],
            'numero' => ['flete_por_kilo', 'doce', 'no es un número'],
            'negativo' => ['limite_credito', '-5', 'entre 0'],
            'entero' => ['orden_minima', '1.500', 'número entero'],
            'dañado' => ['direccion', 'Garc?a Moreno', 'símbolos dañados'],
        ];
    }

    #[DataProvider('datosNoValidos')]
    public function test_a_row_with_a_wrong_value_is_not_saved_at_all(string $columna, string $valor, string $mensaje): void
    {
        $this->cliente(['codigo' => 'CLFRMA-001'], ['email' => 'usado@example.com']);
        $cliente = $this->cliente(['codigo' => 'CLFRJP-001', 'telefono' => '1']);

        $resultado = $this->aplicar("id_cliente;telefono;{$columna}\n{$cliente->id};2;{$valor}\n");

        $this->assertStringContainsString($mensaje, $resultado->errores[0][2]);
        $this->assertSame('1', $cliente->fresh()->telefono);
    }

    public function test_repeated_rows_and_ambiguous_codes_are_not_saved(): void
    {
        $uno = $this->cliente(['codigo' => 'CLFRJP-001', 'telefono' => '1']);
        $this->cliente(['codigo' => 'VIEJO1', 'telefono' => '1']);
        $this->cliente(['codigo' => 'VIEJO1', 'telefono' => '1']);

        $resultado = $this->aplicar("codigo,telefono\nCLFRJP-001,2\nCLFRJP001,3\nVIEJO1,4\n");

        $this->assertSame('2', $uno->fresh()->telefono);
        $this->assertStringContainsString('ya salió en la fila 2', $resultado->errores[0][2]);
        $this->assertStringContainsString('Hay 2 clientes con el código VIEJO1', $resultado->errores[1][2]);
    }

    public function test_a_client_with_the_it_role_is_only_changed_by_it(): void
    {
        $this->empleado('it');
        $cliente = $this->cliente(['codigo' => 'CLFRJP-001', 'telefono' => '1']);
        $cliente->user->assignRole(Access::ROLE_IT);

        $resultado = $this->aplicar("codigo,telefono\nCLFRJP-001,2\n");

        $this->assertStringContainsString('rol IT', $resultado->errores[0][2]);
        $this->assertSame('1', $cliente->fresh()->telefono);
    }

    public function test_each_button_depends_on_its_own_permission(): void
    {
        $rol = Role::create(['name' => 'auxiliar', 'guard_name' => 'web'])->givePermissionTo('usuarios.ver');
        $auxiliar = User::factory()->empresa()->create()->assignRole($rol);
        $this->actingAs($auxiliar);

        Livewire::test(ListUsers::class)->assertActionHidden('respaldarClientes')->assertActionHidden('actualizarClientes')->assertActionHidden('registroClientes');
        $this->get('/admin/users/actualizar-clientes')->assertForbidden();
        $this->get('/admin/users/registro-clientes')->assertForbidden();

        $rol->givePermissionTo('usuarios.respaldar_clientes');
        $this->actingAs($auxiliar->fresh());

        Livewire::test(ListUsers::class)->assertActionVisible('respaldarClientes')->assertActionHidden('actualizarClientes')->assertActionVisible('registroClientes');
        $this->get('/admin/users/actualizar-clientes')->assertForbidden();
        $this->get('/admin/users/registro-clientes')->assertOk();

        $rol->syncPermissions(['usuarios.ver', 'usuarios.actualizar_clientes']);
        $this->actingAs($auxiliar->fresh());

        Livewire::test(ListUsers::class)->assertActionHidden('respaldarClientes')->assertActionVisible('actualizarClientes');
        $this->get('/admin/users/actualizar-clientes')->assertOk();
    }

    public function test_the_record_page_shows_who_did_what(): void
    {
        RegistroClientes::anotar($this->gerente, AccionClientes::Actualizacion, 'marzo.xlsx', 7);

        Livewire::test(RegistroDeClientes::class)
            ->assertCanSeeTableRecords(RegistroClientes::all())
            ->assertSee(['Ana Torres', 'Gerente', 'Actualizó clientes', 'marzo.xlsx']);
    }

    public function test_an_existing_installation_gives_the_permissions_only_to_manager_and_it(): void
    {
        Permission::query()->whereIn('name', ['usuarios.respaldar_clientes', 'usuarios.actualizar_clientes'])->delete();

        (require database_path('migrations/2026_12_30_130100_add_base_clientes_permissions.php'))->up();

        $conPermiso = Permission::findByName('usuarios.actualizar_clientes')->roles->pluck('name')->sort()->values()->all();
        $this->assertSame(['gerente', 'it'], $conPermiso);
    }
}
