<?php

namespace Tests\Feature;

use App\Enums\EstadoSku;
use App\Enums\PrecioPor;
use App\Enums\TarifaIva;
use App\Models\Sku;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportLegacySkusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('legacy');
        $schema = Schema::connection('legacy');

        foreach ([
            'categoria_productos' => ['categoria'], 'subcategoria_productos' => ['subcategoria', 'volumen_total'],
            'marca' => ['marca'], 'status_producto' => ['status'], 'grupo_sku' => ['nombre_grupo'], 'peso_sku' => ['peso_nominal', 'multiplo'],
        ] as $tabla => $columnas) {
            $schema->create($tabla, function (Blueprint $table) use ($columnas): void {
                $table->integer('id')->primary();
                foreach ($columnas as $columna) {
                    $table->string($columna)->nullable();
                }
            });
        }

        $schema->create('productos', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('sku')->default('');
            $table->string('nombre_sku');
            $table->string('descripcion_sku')->nullable();
            foreach (['categoria_id', 'subcategoria_id', 'marca_id', 'status_producto_id', 'grupo_sku_id', 'peso_id'] as $columna) {
                $table->integer($columna)->nullable();
            }
            $table->double('precio_unit_base')->default(1);
            $table->double('iva_prod')->nullable()->default(12);
            $table->integer('granel_switch')->default(0);
            $table->string('img_file')->nullable();
            $table->double('pvp_sku_base')->nullable();
            $table->double('mod_pvp')->nullable()->default(1);
        });

        $legacy = DB::connection('legacy');
        $legacy->table('categoria_productos')->insert([['id' => 5, 'categoria' => 'Cocina'], ['id' => 8, 'categoria' => 'Producto Para Dispensador']]);
        $legacy->table('subcategoria_productos')->insert([['id' => 6, 'subcategoria' => '1 Galón', 'volumen_total' => '1'], ['id' => 8, 'subcategoria' => '20Kg. Dispensador', 'volumen_total' => '20']]);
        $legacy->table('marca')->insert(['id' => 1, 'marca' => 'Compac']);
        $legacy->table('status_producto')->insert([['id' => 1, 'status' => 'Activo'], ['id' => 2, 'status' => 'Inactivo']]);
        $legacy->table('grupo_sku')->insert(['id' => 6, 'nombre_grupo' => 'General']);
        $legacy->table('peso_sku')->insert(['id' => 12, 'peso_nominal' => '4 kg', 'multiplo' => '4']);

        $base = ['categoria_id' => 5, 'subcategoria_id' => 6, 'marca_id' => 1, 'status_producto_id' => 1, 'grupo_sku_id' => 6, 'peso_id' => 12];
        foreach ([
            [...$base, 'id' => 1, 'sku' => 'a-1', 'nombre_sku' => 'Desengrasante', 'precio_unit_base' => 9, 'pvp_sku_base' => 7.125, 'mod_pvp' => 1.3, 'img_file' => 'foto uno.jpg'],
            [...$base, 'id' => 2, 'sku' => 'A-1', 'nombre_sku' => 'Repetido', 'status_producto_id' => 2, 'iva_prod' => 0],
            [...$base, 'id' => 3, 'sku' => 'JB-1', 'nombre_sku' => 'Jabón', 'categoria_id' => 8, 'subcategoria_id' => 8, 'precio_unit_base' => 1.5, 'pvp_sku_base' => 30, 'peso_id' => null],
            [...$base, 'id' => 4, 'sku' => 'AL-1', 'nombre_sku' => 'Alcohol gel', 'pvp_sku_base' => 0, 'categoria_id' => 8, 'subcategoria_id' => 8],
            [...$base, 'id' => 5, 'nombre_sku' => 'Sin código'],
        ] as $fila) {
            $legacy->table('productos')->insert($fila);
        }
    }

    public function test_imports_products_with_catalogs_as_text(): void
    {
        $this->artisan('legacy:importar-skus')->assertSuccessful();

        $sku = Sku::where('legacy_id', 1)->sole();
        $this->assertSame(['A-1', 'cocina', '1_galon', 'Compac', 'General'], [$sku->codigo, $sku->categoria, $sku->presentacion, $sku->marca, $sku->grupo]);
        $this->assertSame(7.125, $sku->precioConIva());
        $this->assertSame(4.0, $sku->peso());
        $this->assertSame(EstadoSku::Activo, $sku->estado);
        $this->assertSame(TarifaIva::General, $sku->iva);
    }

    public function test_repeated_or_missing_codes_are_reported_and_not_saved(): void
    {
        $this->artisan('legacy:importar-skus')
            ->expectsOutputToContain('ya salió en la fila id 1')
            ->expectsOutputToContain('No tiene código')
            ->assertSuccessful();

        $this->assertSame([1, 3, 4], Sku::orderBy('legacy_id')->pluck('legacy_id')->all());
    }

    public function test_price_comes_from_pvp_sku_base_for_the_whole_container(): void
    {
        $this->artisan('legacy:importar-skus')->assertSuccessful();
        Sku::where('legacy_id', 3)->sole()->update(['pvp' => 1.5, 'precio_por' => PrecioPor::Kilo, 'contenido' => 20]);

        $this->artisan('legacy:importar-skus')->assertSuccessful();

        $jabon = Sku::where('legacy_id', 3)->sole();
        $this->assertSame([PrecioPor::Unidad, 30.0, 20.0], [$jabon->precio_por, $jabon->precioConIva(), $jabon->peso()]);
        $this->assertNull(Sku::where('legacy_id', 4)->sole()->precioConIva());
    }

    public function test_copies_photos_and_can_be_repeated(): void
    {
        Storage::fake(Sku::DISCO_FOTOS);
        $carpeta = sys_get_temp_dir().'/fotos-'.uniqid();
        File::ensureDirectoryExists($carpeta);
        $foto = UploadedFile::fake()->image('x.jpg');
        File::copy($foto->getPathname(), "{$carpeta}/foto uno.jpg");

        $this->artisan('legacy:importar-skus')->assertSuccessful();
        $this->assertSame('foto uno.jpg', Sku::where('legacy_id', 1)->sole()->fotoFaltante());

        $this->artisan('legacy:importar-skus', ['--fotos' => $carpeta])->assertSuccessful();
        $this->artisan('legacy:importar-skus', ['--fotos' => $carpeta])->assertSuccessful();
        File::deleteDirectory($carpeta);

        $sku = Sku::where('legacy_id', 1)->sole();
        $this->assertSame(3, Sku::count());
        $this->assertSame("skus/importado-{$sku->id}.jpg", $sku->foto);
        Storage::disk(Sku::DISCO_FOTOS)->assertExists($sku->foto);
        $this->assertNull($sku->fotoFaltante());
    }

    public function test_freight_factor_comes_from_mod_pvp(): void
    {
        $productos = DB::connection('legacy')->table('productos');
        $productos->clone()->where('id', 3)->update(['mod_pvp' => 0]);
        $productos->clone()->where('id', 4)->update(['mod_pvp' => null]);

        // El vacío no pagaba flete en el sistema antiguo: queda en 1 y se avisa.
        $this->artisan('legacy:importar-skus')->expectsOutputToContain('mod_pvp está vacío')->assertSuccessful();

        $this->assertSame([1 => '1.300', 3 => '0.000', 4 => '1.000'], Sku::orderBy('legacy_id')->get()->pluck('factor_flete', 'legacy_id')->all());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('legacy:importar-skus', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Sku::count());
    }
}
