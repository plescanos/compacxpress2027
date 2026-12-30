<?php

namespace Tests\Feature;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Filament\Resources\Skus\Pages\CreateSku;
use App\Filament\Resources\Skus\Pages\EditSku;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Resources\Skus\SkuResource;
use App\Models\Sku;
use App\Models\User;
use App\Support\Catalogo;
use App\Support\PesoSku;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SkuResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs($this->empleado('gerente'));
        Filament::setCurrentPanel('admin');
    }

    private function empleado(string $rol): User
    {
        return User::factory()->empresa()->create()->assignRole($rol);
    }

    public function test_creates_a_product_with_photo(): void
    {
        Storage::fake(Sku::DISCO_FOTOS);

        Livewire::test(CreateSku::class)
            ->fillForm([
                'nombre' => 'Desengrasante',
                'codigo' => ' ds-01 ',
                'categoria' => 'Cocina',
                'presentacion' => 'Galón',
                'pvp' => 12.345,
                'peso_kg' => 4.2,
                'foto' => UploadedFile::fake()->image('foto.jpg'),
            ])
            ->assertSee('PVP: $12.35 con IVA = $10.74 + $1.61 de IVA')
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(SkuResource::getUrl('index'));

        $sku = Sku::sole();
        $this->assertSame('DS-01', $sku->codigo);
        $this->assertSame(EstadoSku::Activo, $sku->estado);
        $this->assertSame('12.345', $sku->pvp);
        Storage::disk(Sku::DISCO_FOTOS)->assertExists($sku->foto);
    }

    public function test_bulk_price_is_multiplied_by_the_content(): void
    {
        Livewire::test(CreateSku::class)
            ->fillForm([
                'nombre' => 'Jabón líquido',
                'codigo' => 'JB-20',
                'categoria' => 'Dispensador',
                'precio_por' => PrecioPor::Kilo->value,
                'contenido' => 20,
                'pvp' => 1.5,
                'peso_kg' => 21,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(30.0, Sku::sole()->precioConIva());
        $this->assertSame(26.087, Sku::sole()->precioSinIva());
    }

    public function test_repeated_code_is_reported_while_typing(): void
    {
        Sku::factory()->create(['codigo' => 'AB-1', 'nombre' => 'Cloro']);

        Livewire::test(CreateSku::class)
            ->set('data.codigo', ' ab-1 ')
            ->assertHasFormErrors(['codigo'])
            ->assertSee('El código AB-1 ya es de')
            ->assertSee('Código repetido')
            ->callAction(TestAction::make('escribirOtroCodigo')->schemaComponent('avisoCodigoRepetido'), ['nuevo' => 'ab-1'])
            ->assertHasFormErrors(['nuevo'])
            ->unmountAction()
            ->callAction(TestAction::make('escribirOtroCodigo')->schemaComponent('avisoCodigoRepetido'), ['nuevo' => 'zz-9'])
            ->assertFormSet(['codigo' => 'ZZ-9'])
            ->assertDontSee('Código repetido')
            ->set('data.codigo', 'AB-1')
            ->callAction(TestAction::make('usarCodigoLibre')->schemaComponent('avisoCodigoRepetido'))
            ->assertFormSet(['codigo' => 'AB-2'])
            ->assertHasNoFormErrors()
            ->assertDontSee('Código repetido');

        $this->assertSame('DS-GAL-2', Sku::siguienteCodigo('ds-gal'));
    }

    public function test_a_repeated_name_needs_something_that_tells_them_apart(): void
    {
        $sku = Sku::factory()->create(['codigo' => 'AB-1', 'nombre' => 'Jabón líquido', 'presentacion' => '1 Galón', 'marca' => null, 'peso_kg' => 1]);

        $pagina = Livewire::test(CreateSku::class)
            ->fillForm(['nombre' => 'JABON LIQUIDO', 'codigo' => 'AB-2', 'etiquetas' => ['Hotel'], 'categoria' => 'cocina', 'presentacion' => '1_galon', 'pvp' => 2, 'peso_kg' => 1])
            ->assertSee('Nombre repetido')
            ->call('create')
            ->assertHasFormErrors(['nombre']);
        $this->assertSame(1, Sku::count());

        $pagina->callAction(TestAction::make('agregarDiferencial')->schemaComponent('avisoNombreRepetido'), ['caracteristicas' => [['nombre' => 'Tapa', 'valor' => 'Con dispensador']]])
            ->assertDontSee('Nombre repetido')
            ->assertSee('Se distingue de AB-1 por: tapa.')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame([['nombre' => 'Tapa', 'valor' => 'Con dispensador']], Sku::where('codigo', 'AB-2')->sole()->caracteristicas);
        Livewire::test(CreateSku::class)->set('data.nombre', 'Jabón líquido')->assertSee('Nombre repetido')
            ->set('data.presentacion', '20kg_sellado')->assertDontSee('Nombre repetido')->assertSee('por: presentación, peso');
    }

    public function test_skus_that_were_already_identical_can_still_be_edited(): void
    {
        [$sku] = Sku::factory()->count(2)->create(['nombre' => 'Cera', 'presentacion' => '1 Galón', 'marca' => null, 'peso_kg' => 1]);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertDontSee('Nombre repetido')
            ->fillForm(['pvp' => 9])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_changing_the_code_warns_and_can_be_undone(): void
    {
        $sku = Sku::factory()->create(['codigo' => 'AB-1']);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertDontSee('Está cambiando el código')
            ->set('data.codigo', 'AB-2')
            ->assertSee('Está cambiando el código')
            ->callAction(TestAction::make('mantenerCodigoSku')->schemaComponent('avisoCodigoSku'))
            ->assertFormSet(['codigo' => 'AB-1'])
            ->assertDontSee('Está cambiando el código');
    }

    public function test_imported_sku_without_weight_can_be_edited_with_a_warning(): void
    {
        $sku = Sku::factory()->create(['peso_kg' => null]);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertSee('Falta el volumen')
            ->fillForm(['nombre' => 'Corregido'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('CORREGIDO', $sku->fresh()->nombre);
    }

    public function test_freight_factor_starts_at_one_and_zero_does_not_need_a_volume(): void
    {
        Livewire::test(CreateSku::class)->assertFormSet(['factor_flete' => 1.0]);
        $sku = Sku::factory()->create(['peso_kg' => null]);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertSee('Falta el volumen')
            ->fillForm(['factor_flete' => null])
            ->call('save')
            ->assertHasFormErrors(['factor_flete' => 'required'])
            ->fillForm(['factor_flete' => -1])
            ->call('save')
            ->assertHasFormErrors(['factor_flete'])
            ->fillForm(['factor_flete' => 0])
            ->assertDontSee('Falta el volumen')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($sku->fresh()->pagaFlete());
        Livewire::test(ListSkus::class)
            ->assertSee('No paga flete')
            ->filterTable('factor_flete')
            ->assertCanSeeTableRecords([$sku])
            ->assertCanNotSeeTableRecords([Sku::factory()->create()]);
    }

    public function test_weight_is_proposed_from_the_content_until_edited_by_hand(): void
    {
        Livewire::test(CreateSku::class)
            ->set('data.nombre', 'Desengrasante')
            ->set('data.presentacion', 'Galón')
            ->assertFormSet(['peso_kg' => 1.0])
            ->set('data.presentacion', 'Caneca 20 L')
            ->assertFormSet(['peso_kg' => 20.0])
            ->set('data.nombre', 'Alcohol antiséptico')
            ->assertFormSet(['peso_kg' => 20.0])
            ->set('data.peso_kg', 16.2)
            ->set('data.presentacion', 'Galón')
            ->assertFormSet(['peso_kg' => 16.2]);
    }

    public function test_editing_offers_the_weight_without_changing_it_alone(): void
    {
        $sku = Sku::factory()->create(['peso_kg' => null, 'presentacion' => 'Galón']);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertFormSet(['peso_kg' => null])
            ->callAction(TestAction::make('usarPesoPropuesto')->schemaComponent('avisoPeso'))
            ->assertFormSet(['peso_kg' => 1.0])
            ->assertDontSee('Falta el volumen');
    }

    #[DataProvider('presentaciones')]
    public function test_reads_the_weight_from_the_presentation(string $presentacion, ?float $peso): void
    {
        $this->assertSame($peso, PesoSku::desdeTexto($presentacion));
    }

    /** @return array<string, array{0: string, 1: ?float}> */
    public static function presentaciones(): array
    {
        return collect([
            'Galón' => 3.785, '5 galones' => 18.925, '1/2 galón' => 1.893, 'Medio galón' => 1.893, '1 1/2 galón' => 5.678,
            'Galón 4 L' => 4.0, 'Litro' => 1.0, 'Botella 500ml' => 0.5, 'Caja 12 x 500 ml' => 6.0, 'Funda 2,5 kg' => 2.5,
            'Sobre 250 g' => 0.25, 'Caja x 12' => null, 'Unidad' => null, 'Rollo 20 lonas' => null, '' => null,
        ])->mapWithKeys(fn (?float $peso, string $texto): array => ["\"{$texto}\"" => [$texto, $peso]])->all();
    }

    public function test_migration_turns_kits_into_skus_with_their_own_price_and_weight(): void
    {
        $jabon = Sku::factory()->create(['codigo' => 'JB', 'nombre' => 'Jabón', 'pvp' => 1.725, 'precio_por' => PrecioPor::Kilo, 'contenido' => 20, 'peso_kg' => 20]);
        $cloro = Sku::factory()->create(['codigo' => 'CL', 'nombre' => 'Cloro', 'pvp' => 5.75, 'peso_kg' => 0.5]);
        $suma = Sku::factory()->create(['descripcion' => 'Para hoteles']);
        $propio = Sku::factory()->create(['pvp' => 25]);
        $pvp = require database_path('migrations/2026_12_27_061000_rename_precio_base_to_pvp_on_skus.php');
        $pvp->down();
        $migracion = require database_path('migrations/2026_12_26_232000_drop_kits_from_skus_table.php');
        $migracion->down();
        DB::table('skus')->where('id', $suma->id)->update(['tipo' => 'kit', 'precio_kit' => 'suma', 'precio_base' => null, 'peso_kg' => null]);
        DB::table('skus')->where('id', $propio->id)->update(['tipo' => 'kit', 'precio_kit' => 'propio', 'peso_kg' => null]);
        DB::table('sku_componentes')->insert([
            ['kit_id' => $suma->id, 'componente_id' => $jabon->id, 'cantidad' => 1],
            ['kit_id' => $suma->id, 'componente_id' => $cloro->id, 'cantidad' => 2],
            ['kit_id' => $propio->id, 'componente_id' => $cloro->id, 'cantidad' => 3],
        ]);

        $migracion->up();
        $pvp->up();

        $suma->refresh();
        $this->assertSame([46.0, 21.0], [$suma->precioConIva(), $suma->peso()]);
        $this->assertSame("Para hoteles\nContiene: 1 × JABÓN (JB), 2 × CLORO (CL).", $suma->descripcion);
        $this->assertSame([25.0, 1.0], [$propio->refresh()->precioConIva(), $propio->peso()]);
    }

    public function test_migration_adds_vat_only_to_prices_that_did_not_include_it(): void
    {
        $aMano = Sku::factory()->create(['pvp' => 11.5]);
        $sinIva = Sku::factory()->create(['pvp' => 10, 'iva' => TarifaIva::Cero]);
        $importado = Sku::factory()->create(['pvp' => 7.125, 'legacy_id' => 5]);
        $migracion = require database_path('migrations/2026_12_27_061000_rename_precio_base_to_pvp_on_skus.php');

        $migracion->down();
        $this->assertEquals([10, 10, 7.125], DB::table('skus')->orderBy('id')->pluck('precio_base')->all());
        $migracion->up();

        $this->assertSame([11.5, 10.0, 7.125], [$aMano->refresh()->precioConIva(), $sinIva->refresh()->precioConIva(), $importado->refresh()->precioConIva()]);
        $this->assertSame([10.0, 10.0], [$aMano->precioSinIva(), $sinIva->precioSinIva()]);
    }

    public function test_replacing_the_photo_deletes_the_old_file(): void
    {
        Storage::fake(Sku::DISCO_FOTOS)->put('skus/vieja.jpg', 'x');
        $sku = Sku::factory()->create(['foto' => 'skus/vieja.jpg']);

        $sku->update(['foto' => null]);

        Storage::disk(Sku::DISCO_FOTOS)->assertMissing('skus/vieja.jpg');
    }

    public function test_catalog_texts_do_not_repeat_by_accents_or_case(): void
    {
        Sku::factory()->create(['categoria' => 'Químicos', 'presentacion' => '1.5 L']);

        $this->assertSame('quimicos', Sku::sole()->categoria);
        $this->assertSame('quimicos', Catalogo::normalizar('categoria', ' QUIMICOS '));
        $this->assertSame(['quimicos' => 'Químicos'], Catalogo::buscar('categoria', 'quimicos'));
        $this->assertSame('15 L', Catalogo::normalizar('presentacion', '15 L'));
        $this->assertSame('Agregar "505"', Catalogo::buscar('presentacion', '505')['505']);
    }

    public function test_tags_are_saved_without_repeating_and_filter_the_list(): void
    {
        $sku = Sku::factory()->create(['nombre' => 'Cloro']);
        $otro = Sku::factory()->create(['nombre' => 'Jabón']);
        $otro->etiquetar(['Envases']);

        Livewire::test(EditSku::class, ['record' => $sku->id])
            ->fillForm(['etiquetas' => ['Promoción', 'PROMOCION', 'Microlimpia']])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(EditSku::class, ['record' => $sku->id])->assertSchemaStateSet(['etiquetas' => ['Microlimpia', 'Promoción']]);

        Livewire::test(ListSkus::class)
            ->filterTable('etiquetas', ['promocion'])
            ->assertCanSeeTableRecords([$sku])
            ->assertCanNotSeeTableRecords([$otro])
            ->resetTableFilters()
            ->searchTable('envases')
            ->assertCanSeeTableRecords([$otro])
            ->assertCanNotSeeTableRecords([$sku]);
        $this->assertSame([$sku->id], Sku::conEtiqueta('Promoción')->pluck('id')->all());
    }

    public function test_list_follows_the_order_of_categories_and_presentations(): void
    {
        $galon = Sku::factory()->create(['nombre' => 'A', 'categoria' => 'Cocina', 'presentacion' => '1 Galón']);
        $sinNada = Sku::factory()->create(['nombre' => 'A', 'categoria' => null]);
        $medioLitro = Sku::factory()->create(['nombre' => 'Z', 'categoria' => 'Cocina', 'presentacion' => '500 ml']);
        $alcohol = Sku::factory()->create(['nombre' => 'Z', 'categoria' => 'Alcohol']);

        Livewire::test(ListSkus::class)->assertCanSeeTableRecords([$alcohol, $medioLitro, $galon, $sinNada], inOrder: true);
    }

    public function test_imported_sku_without_price_can_be_edited_with_a_warning(): void
    {
        $sku = Sku::factory()->create(['pvp' => null]);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertSee('Falta el precio')
            ->fillForm(['nombre' => 'Corregido'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('CORREGIDO', $sku->fresh()->nombre);
    }

    public function test_permissions_decide_who_sees_and_who_manages(): void
    {
        $sku = Sku::factory()->create();

        $this->actingAs($this->empleado('asesor'));
        $this->get(SkuResource::getUrl('index'))->assertOk();
        $this->get(SkuResource::getUrl('view', ['record' => $sku]))->assertOk();
        $this->get(SkuResource::getUrl('edit', ['record' => $sku]))->assertForbidden();
        $this->get(SkuResource::getUrl('create'))->assertForbidden();

        $this->actingAs($this->empleado('despacho'));
        $this->get(SkuResource::getUrl('index'))->assertForbidden();
    }

    public function test_list_finds_skus_without_weight(): void
    {
        $con = Sku::factory()->create();
        $sin = Sku::factory()->create(['peso_kg' => null]);

        Livewire::test(ListSkus::class)
            ->assertCanSeeTableRecords([$con, $sin])
            ->filterTable('sin_peso')
            ->assertCanSeeTableRecords([$sin])
            ->assertCanNotSeeTableRecords([$con]);
    }

    public function test_characteristics_are_open_and_can_be_searched_and_filtered(): void
    {
        $rojo = Sku::factory()->create(['caracteristicas' => [['nombre' => 'Color', 'valor' => 'Rojo']]]);
        $azul = Sku::factory()->create(['caracteristicas' => [['nombre' => 'COLORES', 'valor' => 'Azul'], ['nombre' => '', 'valor' => 'x']]]);
        $this->assertSame([['nombre' => 'Color', 'valor' => 'Azul']], $azul->fresh()->caracteristicas);

        Livewire::test(ListSkus::class)
            ->filterTable('caracteristicas', ['Color: Rojo'])
            ->assertCanSeeTableRecords([$rojo])->assertCanNotSeeTableRecords([$azul])
            ->resetTableFilters()
            ->searchTable('azul')
            ->assertCanSeeTableRecords([$azul])->assertCanNotSeeTableRecords([$rojo]);

        Livewire::test(EditSku::class, ['record' => $rojo->getKey()])
            ->fillForm(['caracteristicas' => [['nombre' => 'Tapa', 'valor' => 'Normal'], ['nombre' => 'tapas', 'valor' => 'Con dispensador']]])
            ->call('save')
            ->assertHasFormErrors(['caracteristicas'])
            ->fillForm(['caracteristicas' => []])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($rojo->fresh()->caracteristicas);
    }

    public function test_only_it_sees_the_file_name_of_a_missing_photo(): void
    {
        Storage::fake(Sku::DISCO_FOTOS)->put('skus/esta.jpg', 'x');
        Sku::factory()->create(['foto' => 'skus/esta.jpg', 'foto_archivo' => 'ya cargada.jpg']);
        Sku::factory()->create(['foto_archivo' => 'jabon galon.jpg']);
        Sku::factory()->create(['foto' => 'skus/perdida.jpg']);

        Livewire::test(ListSkus::class)->assertDontSee(['jabon galon.jpg', 'ya cargada.jpg']);

        $this->actingAs(User::factory()->empresa()->create()->assignRole('it'));
        Livewire::test(ListSkus::class)
            ->assertSee(['jabon galon.jpg', 'perdida.jpg', 'skus/esta.jpg'])
            ->assertDontSee('ya cargada.jpg');
    }

    public function test_the_photo_opens_large_for_anyone_who_sees_the_list(): void
    {
        Storage::fake(Sku::DISCO_FOTOS)->put('skus/esta.jpg', 'x');
        $conFoto = Sku::factory()->create(['nombre' => 'Jabón', 'codigo' => 'JB-1', 'foto' => 'skus/esta.jpg']);
        $sinFoto = Sku::factory()->create(['foto' => 'skus/perdida.jpg']);
        $this->actingAs(User::factory()->empresa()->create()->assignRole('asesor'));

        Livewire::test(ListSkus::class)
            ->assertDontSee('perdida.jpg')
            ->mountAction(TestAction::make('verFoto')->table($conFoto))
            ->assertMountedActionModalSee(['JABÓN', 'JB-1'])
            ->assertMountedActionModalSeeHtml('alt="Foto de JABÓN"');
        $this->assertNull($sinFoto->urlFoto());
    }

    public function test_name_and_code_are_uppercase_and_still_found_in_lowercase(): void
    {
        Livewire::test(CreateSku::class)
            ->set('data.nombre', 'Jabón de limón 500 ml')
            ->assertFormSet(['nombre' => 'JABÓN DE LIMÓN 500 ml'])
            ->fillForm(['codigo' => 'jb-9', 'categoria' => 'Aseo', 'pvp' => 2, 'descripcion' => 'Para baños', 'presentacion' => '500 ml'])
            ->call('create')
            ->assertHasNoFormErrors();

        $sku = Sku::sole();
        $this->assertSame(['JB-9', 'JABÓN DE LIMÓN 500 ml', 'Para baños', '500 ml'], [$sku->codigo, $sku->nombre, $sku->descripcion, $sku->datosPresentacion->nombre]);
        Livewire::test(ListSkus::class)->searchTable('jabón limón')->assertCanSeeTableRecords([$sku]);
        $this->assertCount(1, SkuResource::getGlobalSearchResults('jabón'));
    }

    public function test_migration_uppercases_only_the_saved_names(): void
    {
        $sku = Sku::factory()->create(['descripcion' => 'Con aroma']);
        Sku::query()->whereKey($sku->id)->toBase()->update(['nombre' => 'Champú 250 ml']);

        (require database_path('migrations/2026_12_27_223000_uppercase_sku_names.php'))->up();

        $this->assertSame(['CHAMPÚ 250 ml', 'Con aroma'], [$sku->refresh()->nombre, $sku->descripcion]);
    }
}
