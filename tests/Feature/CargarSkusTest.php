<?php

namespace Tests\Feature;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Sku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class CargarSkusTest extends TestCase
{
    use RefreshDatabase;

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().'/skus-'.uniqid();
        File::ensureDirectoryExists($this->carpeta);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    private function csv(string $texto, string $nombre = 'productos'): string
    {
        File::put("{$this->carpeta}/{$nombre}.csv", $texto);

        return "{$this->carpeta}/{$nombre}.csv";
    }

    public function test_loads_a_folder_of_old_tables_turning_ids_into_words(): void
    {
        $this->csv("id,categoria,slug,orden,image_file,color_barra\n30,Jardín,jardin,1300,j.png,#AABBCC\n", 'categoria_productos');
        $this->csv("id,subcategoria,orden_id,volumen_total\n12,Promoción,1,1\n20,Caneca 25 L,480,1\n", 'subcategoria_productos');
        $this->csv("id,marca\n1,Compac\n", 'marca');
        $this->csv("id,status\n2,Inactivo\n", 'status_producto');
        $this->csv("id,peso_nominal,multiplo\n3,26 kg,26\n", 'peso_sku');
        $this->csv(<<<'CSV'
            id,sku,nombre_sku,descripcion_sku,categoria_id,subcategoria_id,marca_id,status_producto_id,peso_id,pvp,iva_prod
            16,o-ds-01,Abono,"  Con espacios",30,20,1,2,3,12.5,12
            17,C-DC-04,Combo,NULL,5,12,1,1,NULL,3,0
            CSV);

        $this->artisan('skus:cargar', ['archivo' => $this->carpeta])->expectsOutputToContain('Promoción')->assertSuccessful();

        $abono = Sku::where('codigo', 'O-DS-01')->sole();
        $this->assertSame(['jardin', 'caneca_25_l', 'Compac', 'Con espacios'], [$abono->categoria, $abono->presentacion, $abono->marca, $abono->descripcion]);
        $this->assertSame(EstadoSku::Inactivo, $abono->estado);
        $this->assertSame(26.0, $abono->peso());
        $this->assertSame('aabbcc', $abono->datosCategoria->color);
        $this->assertSame(25.0, (float) $abono->datosPresentacion->contenido);
        $combo = Sku::where('codigo', 'C-DC-04')->sole();
        $this->assertNull($combo->presentacion);
        $this->assertSame(['promocion'], $combo->etiquetas->pluck('slug')->all());
        $this->assertCount(0, $abono->etiquetas);
        $this->assertFalse(Presentacion::where('nombre', 'Promoción')->exists());
    }

    public function test_trial_mode_saves_nothing(): void
    {
        $archivo = $this->csv("codigo,nombre,pvp,categoria\nA-1,Cloro,2,Piscinas\n");

        $this->artisan('skus:cargar', ['archivo' => $archivo, '--probar' => true])->expectsOutputToContain('no se guardó nada')->assertSuccessful();

        $this->assertSame(0, Sku::count());
        $this->assertFalse(Categoria::where('nombre', 'Piscinas')->exists());
    }

    public function test_rows_with_errors_are_listed_and_the_others_saved(): void
    {
        $archivo = $this->csv("codigo;nombre;pvp\nA-1;Cloro;$ 2,50\nA-1;Otro;3\n;Sin código;3\nA-4;Mal precio;doce\nA-5;Sin precio;\n");

        $this->artisan('skus:cargar', ['archivo' => $archivo])
            ->expectsOutputToContain('ya salió en la fila 2')
            ->expectsOutputToContain('No tiene código')
            ->expectsOutputToContain('"doce"')
            ->assertSuccessful();

        $this->assertSame([2.5, null], [Sku::where('codigo', 'A-1')->sole()->precioConIva(), Sku::where('codigo', 'A-5')->sole()->precioConIva()]);
        $this->assertSame(2, Sku::count());
    }

    public function test_repeating_updates_by_code_and_keeps_what_the_file_does_not_bring(): void
    {
        Sku::factory()->create(['codigo' => 'A-1', 'nombre' => 'Cloro', 'marca' => 'Compac', 'pvp' => 2, 'peso_kg' => 4]);
        $archivo = $this->csv("codigo,marca,pvp\na-1,,5\n");

        $this->artisan('skus:cargar', ['archivo' => $archivo])->assertSuccessful();
        $this->artisan('skus:cargar', ['archivo' => $archivo])->assertSuccessful();

        $sku = Sku::sole();
        $this->assertSame(['CLORO', 'Compac', 5.0, 4.0], [$sku->nombre, $sku->marca, $sku->precioConIva(), $sku->peso()]);
    }

    public function test_freight_factor_accepts_zero_and_a_blank_cell_keeps_it(): void
    {
        Sku::factory()->create(['codigo' => 'A-1', 'factor_flete' => 0.5]);
        Sku::factory()->create(['codigo' => 'A-2']);
        $archivo = $this->csv("codigo,nombre,factor_flete\nA-1,Uno,\nA-2,Dos,0\nA-3,Tres,\nA-4,Cuatro,-1\nA-5,Cinco,1000\n");

        $this->artisan('skus:cargar', ['archivo' => $archivo])
            ->expectsOutputToContain('factor de flete no es un número válido')
            ->expectsOutputToContain('no puede pasar de 999.999')
            ->assertSuccessful();

        $this->assertSame(['A-1' => '0.500', 'A-2' => '0.000', 'A-3' => '1.000'], Sku::orderBy('codigo')->get()->pluck('factor_flete', 'codigo')->all());
    }

    public function test_tags_column_replaces_the_tags_and_a_blank_cell_keeps_them(): void
    {
        Sku::factory()->create(['codigo' => 'A-1'])->etiquetar(['Envases']);
        Sku::factory()->create(['codigo' => 'A-2'])->etiquetar(['Envases']);

        $this->artisan('skus:cargar', ['archivo' => $this->csv("codigo,etiquetas\nA-1,\"Promoción, PROMOCION | Hotel\"\nA-2,\n")])->assertSuccessful();

        $this->assertSame(['hotel', 'promocion'], Sku::where('codigo', 'A-1')->sole()->etiquetas->pluck('slug')->all());
        $this->assertSame(['envases'], Sku::where('codigo', 'A-2')->sole()->etiquetas->pluck('slug')->all());
    }

    public function test_the_price_includes_vat_and_a_net_price_gets_it_added(): void
    {
        $archivo = $this->csv("codigo,nombre,pvp,precio_base,iva\nA-1,Cloro,11.5,,general\nA-2,Cera,,10,general\nA-3,Jabón,,10,cero\n");
        $this->artisan('skus:cargar', ['archivo' => $archivo])->assertSuccessful();

        $this->assertSame([11.5, 11.5, 10.0], Sku::orderBy('codigo')->get()->map->precioConIva()->all());
        $this->assertSame([10.0, 10.0, 10.0], Sku::orderBy('codigo')->get()->map->precioSinIva()->all());
    }

    public function test_an_edited_bulk_content_survives_a_new_load(): void
    {
        $archivo = $this->csv("codigo,nombre,categoria_id,subcategoria_id,pvp,precio_por\nJ-1,Jabón,8,8,1.5,kilo\n");
        $this->artisan('skus:cargar', ['archivo' => $archivo])->assertSuccessful();
        $this->assertSame([PrecioPor::Kilo, 30.0, 20.0], [Sku::sole()->precio_por, Sku::sole()->precioConIva(), Sku::sole()->peso()]);

        Sku::sole()->update(['contenido' => 18]);
        $this->artisan('skus:cargar', ['archivo' => $archivo])->assertSuccessful();

        $this->assertSame(27.0, Sku::sole()->precioConIva());
    }

    public function test_packs_without_a_size_are_presentations_and_groupings_are_tags(): void
    {
        $this->csv("id,subcategoria,orden_id,volumen_total\n21,Merchandising,900,1\n25,Saco,1010,1\n", 'subcategoria_productos');
        $this->csv("codigo,nombre,subcategoria_id\nA-1,Sal,25\nA-2,Gorra,21\nA-3,Crema,31\n");

        $this->artisan('skus:cargar', ['archivo' => $this->carpeta])->assertSuccessful();

        $sal = Sku::where('codigo', 'A-1')->sole();
        $this->assertSame(['saco', null, 1000], [$sal->presentacion, $sal->peso(), $sal->datosPresentacion->orden]);
        $this->assertSame(['merchandising'], Sku::where('codigo', 'A-2')->sole()->etiquetas->pluck('slug')->all());
        $this->assertSame(1.0, Sku::where('codigo', 'A-3')->sole()->peso());
    }

    public function test_volumes_to_confirm_are_observations_until_confirmed(): void
    {
        $this->csv("id,subcategoria,orden_id,volumen_total\n9,20Kg. Sellado,450,1\n6,1 Galón,300,1\n40,45Kg. Tambor,540,1\n", 'subcategoria_productos');
        $this->csv("codigo,nombre,subcategoria_id\nA-1,Sellado,9\nA-2,Galón,6\nA-3,Tambor,40\n");

        $this->artisan('skus:cargar', ['archivo' => $this->carpeta])
            ->expectsOutputToContain('"20Kg. Sellado" tenía 1')
            ->expectsOutputToContain('"45Kg. Tambor" tenía 1')
            ->doesntExpectOutputToContain('"1 Galón" tenía 1')
            ->assertSuccessful();

        Presentacion::where('legacy_id', 9)->sole()->update(['contenido' => 1, 'volumen_por_revisar' => false]);

        $this->artisan('skus:cargar', ['archivo' => $this->carpeta])->doesntExpectOutputToContain('"20Kg. Sellado" tenía 1')->assertSuccessful();
        $this->assertSame([1.0, 45.0], [Sku::where('codigo', 'A-1')->sole()->peso(), Sku::where('codigo', 'A-3')->sole()->peso()]);
    }

    public function test_reads_excel_and_windows_csv(): void
    {
        $excel = new Writer;
        $excel->openToFile("{$this->carpeta}/lista.xlsx");
        $excel->addRow(Row::fromValues(['Código', 'Nombre', 'PVP', 'Presentación']));
        $excel->addRow(Row::fromValues(['A-1', 'Champú', 7.125, 'Galón']));
        $excel->close();
        $this->csv(mb_convert_encoding("codigo;nombre;pvp\nA-2;Jabón;1\n", 'Windows-1252', 'UTF-8'), 'windows');

        $this->artisan('skus:cargar', ['archivo' => "{$this->carpeta}/lista.xlsx"])->assertSuccessful();
        $this->artisan('skus:cargar', ['archivo' => "{$this->carpeta}/windows.csv"])->assertSuccessful();

        $champu = Sku::where('codigo', 'A-1')->sole();
        $this->assertSame(['CHAMPÚ', 7.125, 1.0], [$champu->nombre, $champu->precioConIva(), $champu->peso()]);
        $this->assertSame('JABÓN', Sku::where('codigo', 'A-2')->sole()->nombre);
    }

    public function test_a_file_it_cannot_read_fails_with_a_reason(): void
    {
        File::put("{$this->carpeta}/roto.xlsx", 'no es un excel');

        $this->artisan('skus:cargar', ['archivo' => "{$this->carpeta}/nada.csv"])->expectsOutputToContain('No existe')->assertFailed();
        $this->artisan('skus:cargar', ['archivo' => "{$this->carpeta}/roto.xlsx"])->expectsOutputToContain('No se pudo abrir')->assertFailed();
    }
}
