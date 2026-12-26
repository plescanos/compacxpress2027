<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportLegacyClientesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('legacy');

        Schema::connection('legacy')->create('usuarios', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['nombre', 'tipo_usuario', 'codigo_cliente', 'nombre_comercial_c', 'ruc_c', 'direccion_c', 'telefono_c', 'notas_c', 'referencia'] as $columna) {
                $table->text($columna)->nullable();
            }
            $table->integer('asesor_id')->nullable()->default(1);
            $table->integer('orden_minima')->nullable()->default(1);
            $table->integer('orden_max')->nullable();
            $table->double('flete_por_kilo')->nullable();
        });

        foreach ([
            ['id' => 1, 'nombre' => 'Admin', 'tipo_usuario' => 'superusuario'],
            ['id' => 5, 'nombre' => 'Asesora', 'tipo_usuario' => 'empresa'],
            ['id' => 10, 'nombre' => 'Contacto', 'tipo_usuario' => 'cliente', 'codigo_cliente' => ' C-10 ', 'nombre_comercial_c' => 'Hotel Andino', 'ruc_c' => '1790012345001', 'direccion_c' => 'Av. Amazonas', 'telefono_c' => '022345678', 'notas_c' => '', 'referencia' => 'Junto al parque', 'asesor_id' => 5, 'orden_minima' => 20, 'orden_max' => 500, 'flete_por_kilo' => 0.125],
            ['id' => 11, 'nombre' => 'Sin asesor real', 'tipo_usuario' => 'cliente', 'codigo_cliente' => 'c-10', 'orden_max' => 0],
            ['id' => 12, 'nombre' => 'No importado', 'tipo_usuario' => 'cliente'],
        ] as $fila) {
            DB::connection('legacy')->table('usuarios')->insert($fila);
        }

        User::factory()->superusuario()->create(['legacy_id' => 1]);
        User::factory()->empresa()->create(['legacy_id' => 5]);
        User::factory()->cliente()->create(['legacy_id' => 10]);
        User::factory()->cliente()->create(['legacy_id' => 11]);
    }

    public function test_imports_commercial_data(): void
    {
        $this->artisan('legacy:importar-clientes')
            ->expectsOutputToContain('no está entre los usuarios importados')
            ->assertSuccessful();

        $this->assertSame(2, Cliente::count());

        $cliente = User::where('legacy_id', 10)->sole()->cliente;
        $this->assertSame('C-10', $cliente->codigo);
        $this->assertSame('Hotel Andino', $cliente->nombre_comercial);
        $this->assertSame('1790012345001', $cliente->ruc);
        $this->assertSame('Junto al parque', $cliente->referencia);
        $this->assertNull($cliente->notas);
        $this->assertSame(5, $cliente->asesor->legacy_id);
        $this->assertSame(20, $cliente->orden_minima);
        $this->assertSame(500, $cliente->cupo_mensual);
        $this->assertSame('0.125', $cliente->flete_por_kilo);
    }

    public function test_default_advisor_is_not_taken_as_an_assignment(): void
    {
        $this->artisan('legacy:importar-clientes')->assertSuccessful();

        $this->assertNull(User::where('legacy_id', 11)->sole()->cliente->asesor_id);
    }

    public function test_zero_monthly_quota_means_no_quota(): void
    {
        $this->artisan('legacy:importar-clientes')->assertSuccessful();

        $this->assertNull(User::where('legacy_id', 11)->sole()->cliente->cupo_mensual);
    }

    public function test_importing_again_does_not_duplicate_and_keeps_credit_data(): void
    {
        $this->artisan('legacy:importar-clientes')->assertSuccessful();
        $cliente = User::where('legacy_id', 10)->sole()->cliente;
        $cliente->update(['limite_credito' => 1500, 'plazo_pago_dias' => 30]);

        $this->artisan('legacy:importar-clientes')->assertSuccessful();

        $this->assertSame(2, Cliente::count());
        $this->assertSame('1500.00', $cliente->fresh()->limite_credito);
        $this->assertSame(30, $cliente->fresh()->plazo_pago_dias);
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('legacy:importar-clientes', ['--dry-run' => true])->assertSuccessful();

        $this->assertNull(User::where('legacy_id', 10)->sole()->cliente->nombre_comercial);
    }
}
