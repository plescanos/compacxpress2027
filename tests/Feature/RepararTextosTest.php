<?php

namespace Tests\Feature;

use App\Filament\Resources\Skus\Pages\CargarSkus;
use App\Filament\Resources\Skus\Pages\ListSkus;
use App\Filament\Resources\Skus\Pages\RepararTextos;
use App\Models\Categoria;
use App\Models\ReparacionTexto;
use App\Models\Sku;
use App\Models\User;
use App\Support\CargaSkus;
use App\Support\ObservacionesSkus;
use App\Support\ReparacionSkus;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class RepararTextosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->entrar('it');
        Filament::setCurrentPanel('admin');
    }

    private function entrar(string $rol): void
    {
        $this->actingAs(User::factory()->empresa()->create()->assignRole($rol));
    }

    private function revisar(string $csv): Testable
    {
        return Livewire::test(CargarSkus::class)
            ->fillForm(['archivos' => [UploadedFile::fake()->createWithContent('productos.csv', $csv)]])
            ->call('revisar')
            ->assertHasNoFormErrors();
    }

    /** @return array{clave: string} */
    private function clave(string $original): array
    {
        return ['clave' => ReparacionTexto::clave($original)];
    }

    public function test_repairs_what_is_saved_only_after_confirming(): void
    {
        $sku = Sku::factory()->create(['nombre' => 'Lavavajillas limÃ³n', 'descripcion' => 'LÃ­quido', 'marca' => 'QuÃ­mica', 'categoria' => 'EconÃ³mica', 'presentacion' => 'CajÃ³n',
            'caracteristicas' => [['nombre' => 'DiseÃ±o', 'valor' => 'limÃ³n']]]);
        $sku->etiquetar(['PromociÃ³n']);
        $otro = Sku::factory()->create(['nombre' => 'JabÃN']);
        $otro->etiquetar(['Promoción', 'PromociÃ³n']);
        $igual = Sku::factory()->create(['nombre' => 'NiÃ±o']);

        $pagina = Livewire::test(RepararTextos::class)
            ->assertSee(['Lavavajillas limón', 'JabÃN', 'escríbalo usted'])
            ->callAction('dejarTexto', arguments: $this->clave('NiÃ±o'))
            ->assertSee('Se deja como está');
        $this->assertSame('Lavavajillas limÃ³n', $sku->refresh()->nombre);

        $pagina->callAction('escribirTexto', ['reparado' => 'Jabón'], $this->clave('JabÃN'))
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('reparar')->schemaComponent('botones', 'content'));

        $sku->refresh();
        $this->assertSame(['Lavavajillas limón', 'Líquido', 'Química', 'economica'], [$sku->nombre, $sku->descripcion, $sku->marca, $sku->categoria]);
        $this->assertSame(['cajon', 'Cajón'], [$sku->presentacion, $sku->datosPresentacion->nombre]);
        $this->assertSame([['nombre' => 'Diseño', 'valor' => 'limón']], $sku->caracteristicas);
        // La dañada y la correcta quedan en una sola.
        $this->assertSame(['Promoción'], $sku->etiquetas->pluck('nombre')->all());
        $this->assertSame(['Promoción'], $otro->refresh()->etiquetas->pluck('nombre')->all());
        $this->assertSame(['Jabón', 'NiÃ±o'], [$otro->nombre, $igual->refresh()->nombre]);
    }

    public function test_merges_a_damaged_category_into_the_right_one(): void
    {
        $sku = Sku::factory()->create(['categoria' => 'JardinerÃ­a']);
        Categoria::where('nombre', 'JardinerÃ­a')->update(['legacy_id' => 900]);
        $correcta = Categoria::create(['nombre' => 'Jardinería']);

        ReparacionSkus::aplicar();

        $this->assertSame($correcta->slug, $sku->refresh()->categoria);
        $this->assertSame(900, (int) Categoria::where('nombre', 'like', 'Jardiner%')->sole()->legacy_id);
    }

    public function test_a_name_that_would_equal_another_sku_is_kept(): void
    {
        $datos = ['presentacion' => '500 ml', 'marca' => null, 'peso_kg' => 1];
        Sku::factory()->create([...$datos, 'codigo' => 'A-1', 'nombre' => 'Jabón limón']);
        $danado = Sku::factory()->create([...$datos, 'codigo' => 'A-2', 'nombre' => 'Jabón limÃ³n']);

        $this->assertSame([['A-2', 'Jabón limón', 'A-1']], ReparacionSkus::aplicar()->choques);
        $this->assertSame('Jabón limÃ³n', $danado->refresh()->nombre);
    }

    public function test_only_it_repairs_what_is_saved(): void
    {
        Sku::factory()->create(['nombre' => 'limÃ³n']);
        Livewire::test(ListSkus::class)->assertSee('Reparar textos (1)');

        $this->entrar('gerente');
        Livewire::test(ListSkus::class)->assertDontSee('Reparar textos');
        Livewire::test(RepararTextos::class)->assertForbidden();
    }

    public function test_the_review_asks_before_loading_and_remembers_the_answers(): void
    {
        $this->entrar('gerente');
        $guardado = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'limÃ³n']);
        $csv = "codigo,nombre,descripcion\nA-1,limÃ³n,JABÃN\nA-2,NiÃ±o,\nA-3,Correcto ñ,\n";

        $this->revisar($csv)
            ->assertSee(['¿Reparamos estos textos? (3)', 'limón', 'Niño'])
            ->assertDontSee('Códigos que ya existen con otro nombre')
            ->callAction('dejarTexto', arguments: $this->clave('NiÃ±o'))
            ->callAction('escribirTexto', ['reparado' => 'JABÓN'], $this->clave('JABÃN'))
            ->assertHasNoActionErrors()
            ->call('cargar')
            ->assertHasNoFormErrors();

        $this->assertSame(['limón', 'JABÓN'], [$guardado->refresh()->nombre, $guardado->descripcion]);
        $this->assertSame('NiÃ±o', Sku::where('codigo', 'A-2')->sole()->nombre);

        // El mismo archivo dañado ya no cambia nada.
        $this->revisar($csv)->assertSee('No hay nada que guardar');
    }

    public function test_a_text_with_lost_letters_does_not_replace_a_good_one(): void
    {
        $sku = Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Jabón', 'descripcion' => null]);

        $this->revisar("codigo,nombre,descripcion\nA-1,Jab?n,l?quido\n")->call('cargar');

        $this->assertSame(['Jabón', 'l?quido'], [$sku->refresh()->nombre, $sku->descripcion]);
    }

    public function test_the_observations_excel_still_matches_a_damaged_file(): void
    {
        $productos = tempnam(sys_get_temp_dir(), 'p').'.csv';
        $excel = tempnam(sys_get_temp_dir(), 'o').'.xlsx';
        file_put_contents($productos, "codigo,nombre\nA-1,limÃ³n\nA-1,jabÃ³n\n");
        $archivos = [CargaSkus::PRODUCTOS => $productos];
        ObservacionesSkus::descargar($excel, $archivos, [3 => ['codigo' => 'A-2']]);

        CargaSkus::ejecutar([...$archivos, ObservacionesSkus::TABLA => $excel], prueba: false);
        unlink($productos);
        unlink($excel);

        $this->assertSame(['A-1' => 'limón', 'A-2' => 'jabón'], Sku::orderBy('codigo')->pluck('nombre', 'codigo')->all());
    }
}
