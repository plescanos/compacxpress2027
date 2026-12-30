<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Armados\Pages\HistorialArmados;
use App\Filament\Resources\Armados\Pages\ManageArmados;
use App\Filament\Resources\Clientes\Pages\ProductosCliente;
use App\Filament\Resources\ListasProductos\Pages\EditListaProducto;
use App\Filament\Resources\ListasProductos\RelationManagers\SkusRelationManager;
use App\Filament\Resources\Skus\Pages\CreateSku;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Models\Armado;
use App\Models\CambioArmado;
use App\Models\Cliente;
use App\Models\Componente;
use App\Models\ListaProducto;
use App\Models\Sku;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ArmadoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->entrarComo('it');
        Filament::setCurrentPanel('admin');
    }

    private function entrarComo(string $rol): User
    {
        $user = User::factory()->empresa()->create()->assignRole($rol);
        $this->actingAs($user);

        return $user;
    }

    private function caneca(string $codigo, string $nombre = 'JABON CORPORAL 30 KG. DISPENSADOR'): Sku
    {
        return Sku::factory()->create(['codigo' => $codigo, 'nombre' => $nombre]);
    }

    private function franquiciado(Sku ...$skus): Cliente
    {
        $lista = ListaProducto::factory()->create();
        $lista->skus()->attach(array_column($skus, 'id'));
        $user = User::factory()->cliente()->create(['tipo_cliente' => 'franquiciado']);

        return Cliente::factory()->create(['user_id' => $user->id, 'flete_por_kilo' => 0.1, 'lista_producto_id' => $lista->id]);
    }

    #[TestWith(['C-DI04-004', 'DESINFECTANTE CANECA 20 KG', '004'])]
    #[TestWith(['c-da07-003', 'DESINFECTANTE LAVANDA 20 KG. INDUSTRIAL', '003'])]
    #[TestWith(['G-DA05-007', 'JABON 30 KG. DISPENSADOR', '007'])]
    #[TestWith(['C-DP-004', 'PERFUME LAVANDA 220 ml', null])]
    #[TestWith(['VR-PCK-004', 'PACK HOGAR', null])]
    #[TestWith(['EM-CDS-001', 'EMPAQUE REPUESTO TAPA CANECA', null])]
    #[TestWith(['G-DA05-099', 'JABON CANECA 30 KG', null])]
    public function test_only_containers_get_the_build_of_their_ending(string $codigo, string $nombre, ?string $armado): void
    {
        $this->assertSame($armado, $this->caneca($codigo, $nombre)->refresh()->armado);
    }

    public function test_only_the_004_starts_confirmed_and_for_franchisees(): void
    {
        $this->assertSame(['004'], Armado::query()->where('por_confirmar', false)->pluck('terminacion')->all());
        $this->assertSame([ClientType::Franquiciado], Armado::query()->firstWhere('terminacion', '004')->tipos_cliente->all());
        $this->assertSame(10, Armado::query()->count());
    }

    public function test_build_distinguishes_two_skus_with_the_same_name_when_loading(): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'sku').'.csv';
        file_put_contents($archivo, "codigo,nombre,categoria,pvp\nG-BI04-005,JABON 30 KG. DISPENSADOR,Limpieza,30\nG-BI04-007,JABON 30 KG. DISPENSADOR,Limpieza,30\n");

        $this->artisan('skus:cargar', ['archivo' => $archivo])->assertSuccessful();

        $this->assertSame(['G-BI04-005' => '005', 'G-BI04-007' => '007'], Sku::query()->orderBy('codigo')->pluck('armado', 'codigo')->all());
    }

    public function test_changing_a_build_is_recorded_with_who_and_the_previous_value(): void
    {
        $armado = Armado::query()->firstWhere('terminacion', '002');
        $verde = Componente::withoutEvents(fn (): Componente => Componente::query()->create(['tipo' => 'envase', 'nombre' => 'Caneca verde']));

        Livewire::test(ManageArmados::class)
            ->callAction(TestAction::make('edit')->table($armado), ['partes' => ['envase' => $verde->id], 'tipos_cliente' => ['corporativo', 'hotelero']])
            ->assertHasNoFormErrors();

        $armado->refresh();
        // Al decidir para quién es, deja de ser provisional.
        $this->assertFalse($armado->por_confirmar);
        $cambio = CambioArmado::query()->sole();
        $this->assertSame([auth()->user()->name, auth()->user()->cargo(), 'Envase 002 cambiado'], [$cambio->nombre, $cambio->cargo, $cambio->titulo()]);
        $this->assertSame([
            'Caneca o bidón: de "Caneca azul reciclada de 30 kg" a "Caneca verde"',
            'Para quién: de "Hotelero (provisional)" a "Corporativo y hotelero"',
        ], $cambio->textos());

        Livewire::test(HistorialArmados::class)->assertCanSeeTableRecords([$cambio])->assertSee('Caneca verde');
    }

    public function test_a_new_build_reaches_the_containers_that_already_had_its_ending(): void
    {
        $caneca = $this->caneca('G-BI04-011');
        $otro = $this->caneca('G-BI-011', 'PERFUME 220 ml');

        Livewire::test(ManageArmados::class)
            ->callAction('create', ['terminacion' => '011', 'partes' => ['envase' => Componente::query()->firstWhere('codigo', 'C6')->id], 'tipos_cliente' => ['industrial']])
            ->assertHasNoFormErrors();

        $this->assertSame(['011', null], [$caneca->refresh()->armado, $otro->refresh()->armado]);
        $this->assertSame(['Envase 011 creado', 'SKU G-BI04-011 cambiado'], CambioArmado::query()->get()->map->titulo()->sort()->values()->all());

        $this->assertFalse(auth()->user()->can('delete', Armado::query()->firstWhere('terminacion', '011')));
        $this->assertTrue(auth()->user()->can('delete', Armado::query()->firstWhere('terminacion', '010')));
    }

    public function test_provisional_values_are_only_shown_to_it(): void
    {
        $armado = Armado::query()->firstWhere('terminacion', '009');
        $sku = $this->caneca('G-BI04-009');
        $cliente = $this->franquiciado($sku);
        $this->assertNotNull($sku->avisoPara([ClientType::Franquiciado]));

        $this->entrarComo('gerente');

        Livewire::test(ManageArmados::class)
            ->assertTableColumnStateSet('para_quien', 'Por definir', $armado)
            ->assertDontSee('Provisional')
            ->mountAction(TestAction::make('edit')->table($armado))
            ->assertDontSee('distribuidor')
            ->callMountedAction()
            ->assertHasNoFormErrors();
        Livewire::test(ProductosCliente::class, ['record' => $cliente->id])->assertDontSee('no es para este tipo de cliente');

        // Guardar sin verlo no lo borra ni lo confirma.
        $this->assertTrue($armado->refresh()->por_confirmar);
        $this->assertSame([ClientType::Distribuidor], $armado->tipos_cliente->all());
    }

    public function test_warns_without_removing_products_that_are_not_for_the_client_type(): void
    {
        Armado::query()->firstWhere('terminacion', '008')->update(['por_confirmar' => false]);
        $ajeno = $this->caneca('C-DI04-008', 'DESINFECTANTE CANECA 35 KG');
        $propio = $this->caneca('C-DI04-004', 'DESINFECTANTE CANECA 20 KG');
        $comun = Sku::factory()->create();
        $cliente = $this->franquiciado($ajeno, $propio, $comun);
        $this->entrarComo('gerente');

        Livewire::test(ProductosCliente::class, ['record' => $cliente->id])
            ->assertSee('Un producto no es para este tipo de cliente')
            ->assertCanSeeTableRecords([$ajeno, $propio, $comun])
            ->assertTableColumnStateSet('no_corresponde', 'Es para corporativo, no para franquiciado', $ajeno)
            ->assertTableColumnStateSet('no_corresponde', null, $propio)
            ->filterTable('no_corresponde')
            ->assertCanSeeTableRecords([$ajeno])
            ->assertCanNotSeeTableRecords([$propio, $comun]);

        $lista = fn () => Livewire::test(SkusRelationManager::class, ['ownerRecord' => $cliente->listaProducto, 'pageClass' => EditListaProducto::class]);
        $lista()->assertTableColumnVisible('no_corresponde')->filterTable('no_corresponde')->assertCanSeeTableRecords([$ajeno])->assertCanNotSeeTableRecords([$propio, $comun]);

        // La excepción del SKU manda sobre su armado.
        Livewire::test(EditSku::class, ['record' => $ajeno->id])
            ->fillForm(['tipos_cliente' => ['corporativo', 'franquiciado']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($ajeno->refresh()->avisoPara([ClientType::Franquiciado]));
        $this->assertSame(['Para quién, solo este SKU: de "vacío" a "Corporativo y franquiciado"'], CambioArmado::query()->latest('id')->first()->textos());
        $lista()->assertTableColumnHidden('no_corresponde');
    }

    public function test_build_follows_the_code_in_the_form_unless_it_was_chosen_by_hand(): void
    {
        Livewire::test(CreateSku::class)
            ->fillForm(['nombre' => 'JABON 30 KG. DISPENSADOR', 'codigo' => 'G-BI04-005'])
            ->assertSchemaStateSet(['armado' => '005'])
            ->fillForm(['codigo' => 'G-BI04-007'])
            ->assertSchemaStateSet(['armado' => '007'])
            ->fillForm(['armado' => null])
            ->fillForm(['codigo' => 'G-BI04-006'])
            ->assertSchemaStateSet(['armado' => null]);
    }

    public function test_only_who_manages_products_opens_the_panel(): void
    {
        $this->entrarComo('asesor');

        $this->get(ArmadoResource::getUrl())->assertForbidden();
        $this->get(ArmadoResource::getUrl('historial'))->assertForbidden();
    }

    public function test_migration_assigns_the_build_to_existing_containers(): void
    {
        $migraciones = ['--path' => ['database/migrations/2026_12_30_173000_create_armados_table.php', 'database/migrations/2026_12_30_210000_create_componentes_tables.php']];
        $this->artisan('migrate:rollback', $migraciones);
        $fila = ['estado' => 'activo', 'precio_por' => 'unidad', 'iva' => 'general', 'factor_flete' => 1];
        Sku::query()->toBase()->insert([
            ['codigo' => 'G-BI04-007', 'nombre' => 'JABON 30 KG. DISPENSADOR', ...$fila],
            ['codigo' => 'C-DP-004', 'nombre' => 'PERFUME 220 ml', ...$fila],
        ]);

        $this->artisan('migrate', $migraciones);

        $this->assertSame(['C-DP-004' => null, 'G-BI04-007' => '007'], Sku::query()->orderBy('codigo')->pluck('armado', 'codigo')->all());
    }
}
