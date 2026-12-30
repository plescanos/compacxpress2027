<?php

namespace Tests\Feature;

use App\Filament\Resources\Armados\ArmadoResource;
use App\Filament\Resources\Armados\Pages\ManageArmados;
use App\Filament\Resources\Clientes\Pages\ProductosCliente;
use App\Filament\Resources\Componentes\ComponenteResource;
use App\Filament\Resources\Componentes\Pages\ManageComponentes;
use App\Filament\Resources\ListasProductos\Pages\EditListaProducto;
use App\Filament\Resources\ListasProductos\RelationManagers\SkusRelationManager;
use App\Filament\Resources\TiposComponente\Pages\ManageTiposComponente;
use App\Filament\Resources\TiposComponente\TipoComponenteResource;
use App\Models\Armado;
use App\Models\CambioArmado;
use App\Models\Cliente;
use App\Models\Componente;
use App\Models\ListaProducto;
use App\Models\Sku;
use App\Models\TipoComponente;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ComponenteTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRACION = ['--path' => ['database/migrations/2026_12_30_210000_create_componentes_tables.php']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->entrarComo('gerente');
        Filament::setCurrentPanel('admin');
    }

    private function entrarComo(string $rol): void
    {
        $this->actingAs(User::factory()->empresa()->create()->assignRole($rol));
    }

    private function armado(string $terminacion): Armado
    {
        return Armado::query()->firstWhere('terminacion', $terminacion);
    }

    private function componente(string $nombre): Componente
    {
        return Componente::query()->where('nombre', $nombre)->sole();
    }

    private function franquiciado(ListaProducto $lista): Cliente
    {
        $user = User::factory()->cliente()->create(['tipo_cliente' => 'franquiciado']);

        return Cliente::factory()->create(['user_id' => $user->id, 'flete_por_kilo' => 0.1, 'lista_producto_id' => $lista->id]);
    }

    public function test_starts_with_the_parts_of_the_factory_poster(): void
    {
        $this->assertSame('Caneca blanca de 20 kg + tapa para caneca de 20 kg + etiqueta comercial + sello rojo de plástico', $this->armado('001')->descripcion());
        $this->assertSame('Caneca azul reciclada de 30 kg + tapa reciclada para caneca de 30 kg + accesorio de la tapa + respirador + etiqueta genérica + sello rojo de plástico', $this->armado('006')->descripcion());
        $this->assertSame('Caneca reciclada de 220 kg + tapa reciclada para caneca de 220 kg + etiqueta comercial + sello rojo de plástico', $this->armado('010')->descripcion());
    }

    public function test_migration_keeps_what_was_already_edited_and_can_be_undone(): void
    {
        $this->artisan('migrate:rollback', self::MIGRACION);
        $this->assertEquals(['Caneca azul reciclada', 30, 1, 1, 'Genérica'], array_values((array) DB::table('armados')->where('terminacion', '006')
            ->first(['envase', 'capacidad_kg', 'respirador', 'tapa_con_accesorio', 'etiqueta'])));
        DB::table('armados')->where('terminacion', '003')->update(['envase' => 'Bidón verde', 'capacidad_kg' => 25.5, 'etiqueta' => 'comercial']);
        DB::table('armados')->insert(['terminacion' => '011', 'envase' => 'Tanque', 'respirador' => true, 'etiqueta' => 'Hotel']);

        $this->artisan('migrate', self::MIGRACION);

        $this->assertStringStartsWith('Bidón verde de 25.5 kg + tapa', $this->armado('003')->descripcion());
        $this->assertSame(['Etiqueta comercial'], $this->armado('003')->componentesDe('etiqueta')->pluck('nombre')->all());
        $this->assertSame('Tanque + respirador + etiqueta hotel + sello rojo de plástico', $this->armado('011')->descripcion());
    }

    public function test_adds_a_part_from_the_open_tab_and_rejects_repeated_ones(): void
    {
        $pantalla = fn () => Livewire::withQueryParams(['tab' => 'accesorio'])->test(ManageComponentes::class);
        $pantalla()
            ->callAction('create', ['nombre' => 'llave dispensadora', 'codigo' => 'a1'])
            ->assertHasNoFormErrors()
            ->assertCanSeeTableRecords([$this->componente('Llave dispensadora')])
            ->assertCanNotSeeTableRecords([$this->componente('Etiqueta comercial')]);

        $this->assertSame(['accesorio', 'A1'], [$this->componente('Llave dispensadora')->tipo, $this->componente('Llave dispensadora')->codigo]);
        $this->assertSame('Pieza Llave dispensadora creada', CambioArmado::query()->sole()->titulo());

        $pantalla()->callAction('create', ['nombre' => 'LLAVE  Dispensadora'])->assertHasFormErrors(['nombre']);
        $pantalla()->callAction('create', ['nombre' => 'Otra', 'codigo' => 'A1 '])->assertHasFormErrors(['codigo']);
    }

    public function test_a_new_kind_of_part_can_be_used_in_the_builds(): void
    {
        Livewire::test(ManageTiposComponente::class)
            ->callAction('create', ['nombre' => 'Válvula', 'plural' => 'Válvulas'])
            ->assertHasNoFormErrors();
        $valvula = Componente::query()->create(['tipo' => 'valvula', 'nombre' => 'Válvula de bola']);
        $armado = $this->armado('004');

        Livewire::test(ManageComponentes::class)->assertSee('Válvulas');
        Livewire::test(ManageArmados::class)
            ->callAction(TestAction::make('edit')->table($armado), ['partes' => ['valvula' => $valvula->id, 'accesorio' => [$this->componente('Respirador')->id]]])
            ->assertHasNoFormErrors()
            ->assertTableColumnStateSet('partes_valvula', 'Válvula de bola', $armado);

        $this->assertSame(['Accesorio: de "vacío" a "Respirador"', 'Válvula: de "vacío" a "Válvula de bola"'], CambioArmado::query()->latest('id')->first()->textos());
        // Lo que no se tocó sigue igual.
        $this->assertSame(['Etiqueta comercial'], $armado->refresh()->componentesDe('etiqueta')->pluck('nombre')->all());
    }

    public function test_a_part_can_be_added_from_the_build_form(): void
    {
        $armado = $this->armado('004');

        Livewire::test(ManageArmados::class)
            ->mountAction(TestAction::make('edit')->table($armado))
            ->callAction(TestAction::make('createOption')->schemaComponent('partes.tapa'), ['nombre' => 'Tapa dosificadora'])
            ->assertHasNoFormErrors()
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['Tapa dosificadora'], $armado->refresh()->componentesDe('tapa')->pluck('nombre')->all());
    }

    public function test_used_parts_and_kinds_are_not_deleted_and_inactive_ones_stay_where_they_are(): void
    {
        $usada = $this->componente('Tapa para caneca de 20 kg');
        $libre = Componente::query()->create(['tipo' => 'tapa', 'nombre' => 'Tapa azul']);

        Livewire::test(ManageComponentes::class)
            ->assertActionHidden(TestAction::make('delete')->table($usada))
            ->callAction(TestAction::make('delete')->table($libre));
        $this->assertModelMissing($libre);
        Livewire::test(ManageTiposComponente::class)
            ->assertActionHidden(TestAction::make('delete')->table(TipoComponente::query()->firstWhere('slug', 'tapa')));

        $usada->update(['activo' => false]);
        $campo = TestAction::make('edit')->table($this->armado('001'));
        Livewire::test(ManageArmados::class)
            ->callAction($campo, ['por_confirmar' => false])
            ->assertHasNoFormErrors()
            ->mountAction(TestAction::make('edit')->table($this->armado('002')))
            ->fillForm(['partes.tapa' => $usada->id])
            ->callMountedAction()
            ->assertHasFormErrors(['partes.tapa']);
        $this->assertTrue($this->armado('001')->componentes->contains($usada));
    }

    public function test_builds_show_their_combination_and_each_number_opens_its_build(): void
    {
        $armado = $this->armado('009');
        $url = ArmadoResource::urlEditar($armado);

        Livewire::test(ManageArmados::class)
            ->assertTableColumnStateSet('combinacion', $armado->descripcion(), $armado)
            ->filterTable('pieza', $armado->componentesDe('envase')->first()->id)
            ->assertCanSeeTableRecords([$armado])
            ->assertCanNotSeeTableRecords([$this->armado('001')]);
        Livewire::test(ManageArmados::class)
            ->searchTable('220')
            ->assertCanSeeTableRecords([$this->armado('010')])
            ->assertCanNotSeeTableRecords([$armado]);
        Livewire::test(ManageComponentes::class)
            ->assertSeeHtml('href="'.e($url).'"')
            ->assertSee('se llena sola');

        // Los enlaces abren el formulario, no solo la lista.
        parse_str(parse_url($url, PHP_URL_QUERY), $editar);
        Livewire::withQueryParams($editar)->test(ManageArmados::class)
            ->call('mountDefaultActions')
            ->assertSchemaStateSet(['terminacion' => '009']);
    }

    public function test_a_kind_cannot_be_limited_to_one_while_a_build_has_several(): void
    {
        Livewire::test(ManageTiposComponente::class)
            ->callAction(TestAction::make('edit')->table(TipoComponente::query()->firstWhere('slug', 'accesorio')), ['varios' => false])
            ->assertHasFormErrors(['varios']);
    }

    public function test_deleting_a_build_records_the_parts_it_had(): void
    {
        $this->armado('009')->delete();

        $this->assertContains('Caneca o bidón: Caneca reciclada de 60 kg', CambioArmado::query()->sole()->textos());
    }

    public function test_only_who_manages_products_opens_the_module(): void
    {
        $this->entrarComo('asesor');

        $this->get(ComponenteResource::getUrl())->assertForbidden();
        $this->get(TipoComponenteResource::getUrl())->assertForbidden();
    }

    public function test_a_product_out_of_the_standard_can_be_allowed_to_one_client(): void
    {
        $this->armado('003')->update(['por_confirmar' => false]);
        $sku = Sku::factory()->create(['codigo' => 'C-DI04-003', 'nombre' => 'DESINFECTANTE CANECA 20 KG']);
        $lista = ListaProducto::factory()->create();
        $lista->skus()->attach($sku);
        [$cliente, $otro] = [$this->franquiciado($lista), $this->franquiciado($lista)];
        $pantalla = fn (Cliente $de) => Livewire::test(ProductosCliente::class, ['record' => $de->id]);
        $aviso = 'Un producto no es para este tipo de cliente';

        $pantalla($cliente)->assertSee($aviso)
            ->callAction(TestAction::make('permitir')->table($sku), ['motivo' => 'Lo pidió con genérica'])
            ->assertHasNoFormErrors()
            ->assertDontSee($aviso)
            ->assertSee('Permitido solo a este cliente: Lo pidió con genérica');
        $pantalla($otro)->assertSee($aviso);
        $this->assertSame(['Permitido fuera de su tipo: de "No" a "Sí"', 'Motivo: de "vacío" a "Lo pidió con genérica"'], CambioArmado::query()->latest('id')->first()->textos());

        // La lista deja de avisar solo cuando se permitió a todos los que la usan.
        $enLista = fn () => Livewire::test(SkusRelationManager::class, ['ownerRecord' => $lista, 'pageClass' => EditListaProducto::class]);
        $enLista()->assertTableColumnVisible('no_corresponde');
        $otro->permitirProductos([$sku->id]);
        $enLista()->assertTableColumnHidden('no_corresponde');

        // Quitar su factor propio no borra el permiso, y quitar el permiso devuelve el aviso sin quitar el producto.
        $cliente->ponerFactor([$sku->id], 0.5);
        $cliente->ponerFactor([$sku->id], null);
        $pantalla($cliente)->assertDontSee($aviso)
            ->callAction(TestAction::make('dejarDePermitir')->table($sku))
            ->assertSee($aviso)
            ->assertCanSeeTableRecords([$sku]);
        $this->assertDatabaseMissing('cliente_sku', ['cliente_id' => $cliente->id]);

        // El que se le quita al cliente pierde el permiso: si vuelve, se avisa otra vez.
        $otro->quitarProductos([$sku->id]);
        $otro->agregarProductos([$sku->id]);
        $this->assertNotNull($otro->avisoDe($sku));
    }
}
