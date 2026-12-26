<?php

namespace Tests\Feature;

use App\Enums\EstadoSku;
use App\Enums\PrecioKit;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Enums\TipoSku;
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
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
                'precio_base' => 12.345,
                'peso_kg' => 4.2,
                'foto' => UploadedFile::fake()->image('foto.jpg'),
            ])
            ->assertSee('Precio de venta: $12.345 sin IVA, $14.20 con IVA')
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(SkuResource::getUrl('index'));

        $sku = Sku::sole();
        $this->assertSame('DS-01', $sku->codigo);
        $this->assertSame(TipoSku::Simple, $sku->tipo);
        $this->assertSame(EstadoSku::Activo, $sku->estado);
        $this->assertSame('12.345', $sku->precio_base);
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
                'precio_base' => 1.5,
                'peso_kg' => 21,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(30.0, Sku::sole()->precio());
        $this->assertSame(34.5, Sku::sole()->precioConIva());
    }

    public function test_creates_a_kit_that_adds_up_its_components(): void
    {
        $undoRepeaterFake = Repeater::fake();
        $gravado = Sku::factory()->create(['precio_base' => 10, 'peso_kg' => 2]);
        $sinIva = Sku::factory()->create(['precio_base' => 5, 'peso_kg' => 0.5, 'iva' => TarifaIva::Cero]);

        Livewire::test(CreateSku::class)
            ->fillForm([
                'tipo' => TipoSku::Kit->value,
                'nombre' => 'Kit de limpieza',
                'codigo' => 'KIT-01',
                'categoria' => 'Kits',
                'precio_kit' => PrecioKit::Suma->value,
                'componentes' => [
                    ['componente_id' => $gravado->id, 'cantidad' => 2],
                    ['componente_id' => $sinIva->id, 'cantidad' => 1],
                ],
            ])
            ->assertSee('Precio de venta: $25.00 sin IVA, $28.00 con IVA')
            ->assertSee('Peso del kit: 4.5 kg')
            ->call('create')
            ->assertHasNoFormErrors();
        $undoRepeaterFake();

        $kit = Sku::where('codigo', 'KIT-01')->sole();
        $this->assertSame(25.0, $kit->precio());
        $this->assertSame(28.0, $kit->precioConIva());
        $this->assertSame(4.5, $kit->peso());

        $gravado->update(['precio_base' => 11]);
        $this->assertSame(27.0, $kit->fresh()->precio());
    }

    public function test_kit_with_its_own_price_does_not_follow_its_components(): void
    {
        $sku = Sku::factory()->create(['precio_base' => 10]);
        $kit = Sku::factory()->kit([[$sku, 3]], precioPropio: 25)->create();

        $sku->update(['precio_base' => 50]);

        $this->assertSame(25.0, $kit->fresh()->precio());
        $this->assertSame(150.0, $kit->fresh()->precioPorSeparado());
    }

    public function test_a_kit_needs_components(): void
    {
        Livewire::test(CreateSku::class)
            ->fillForm(['tipo' => TipoSku::Kit->value, 'nombre' => 'Vacío', 'codigo' => 'K', 'categoria' => 'Kits', 'componentes' => []])
            ->call('create')
            ->assertHasFormErrors(['componentes']);
    }

    public function test_repeated_code_is_reported_while_typing(): void
    {
        Sku::factory()->create(['codigo' => 'AB-1', 'nombre' => 'Cloro']);

        Livewire::test(CreateSku::class)
            ->set('data.codigo', ' ab-1 ')
            ->assertHasFormErrors(['codigo'])
            ->assertSee('El código AB-1 ya es de');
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

    public function test_warns_about_the_kits_affected_by_a_change(): void
    {
        $sku = Sku::factory()->create();
        Sku::factory()->kit([[$sku, 1]])->create(['nombre' => 'Kit que suma']);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertDontSee('Kit que suma')
            ->set('data.precio_base', 99)
            ->assertSee('Este precio también cambia el de otros kits')
            ->assertSee('Kit que suma')
            ->set('data.estado', EstadoSku::Inactivo->value)
            ->assertSee('Este SKU es parte de un kit activo');
    }

    public function test_imported_sku_without_weight_can_be_edited_with_a_warning(): void
    {
        $sku = Sku::factory()->create(['peso_kg' => null]);

        Livewire::test(EditSku::class, ['record' => $sku->getRouteKey()])
            ->assertSee('Falta el peso')
            ->fillForm(['nombre' => 'Corregido'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Corregido', $sku->fresh()->nombre);
    }

    public function test_weight_is_proposed_from_the_content_until_edited_by_hand(): void
    {
        Livewire::test(CreateSku::class)
            ->set('data.nombre', 'Desengrasante')
            ->set('data.presentacion', 'Galón')
            ->assertFormSet(['peso_kg' => 3.785])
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
            ->assertFormSet(['peso_kg' => 3.785])
            ->assertDontSee('Falta el peso');
    }

    #[DataProvider('presentaciones')]
    public function test_reads_the_weight_from_the_presentation(string $presentacion, ?float $peso): void
    {
        $this->assertSame($peso, PesoSku::proponer($presentacion));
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

    public function test_turning_a_kit_into_a_product_drops_its_components(): void
    {
        $kit = Sku::factory()->kit([[Sku::factory()->create(), 2]])->create();

        $kit->update(['tipo' => TipoSku::Simple, 'precio_base' => 5, 'peso_kg' => 1]);

        $this->assertSame(0, $kit->componentes()->count());
        $this->assertNull($kit->fresh()->precio_kit);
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
}
