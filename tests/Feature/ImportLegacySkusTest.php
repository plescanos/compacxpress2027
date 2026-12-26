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
        $legacy->table('categoria_productos')->insert([['id' => 1, 'categoria' => 'Cocina'], ['id' => 8, 'categoria' => 'Dispensador']]);
        $legacy->table('subcategoria_productos')->insert([['id' => 1, 'subcategoria' => 'Galón', 'volumen_total' => '1'], ['id' => 8, 'subcategoria' => 'Caneca 20', 'volumen_total' => '20']]);
        $legacy->table('marca')->insert(['id' => 1, 'marca' => 'Compac']);
        $legacy->table('status_producto')->insert([['id' => 1, 'status' => 'Activo'], ['id' => 2, 'status' => 'Inactivo']]);
        $legacy->table('grupo_sku')->insert(['id' => 6, 'nombre_grupo' => 'General']);
        $legacy->table('peso_sku')->insert(['id' => 12, 'peso_nominal' => '4 kg', 'multiplo' => '4']);

        $base = ['categoria_id' => 1, 'subcategoria_id' => 1, 'marca_id' => 1, 'status_producto_id' => 1, 'grupo_sku_id' => 6, 'peso_id' => 12];
        foreach ([
            [...$base, 'id' => 1, 'sku' => 'a-1', 'nombre_sku' => 'Desengrasante', 'precio_unit_base' => 7.125, 'img_file' => 'foto uno.jpg'],
            [...$base, 'id' => 2, 'sku' => 'A-1', 'nombre_sku' => 'Repetido', 'status_producto_id' => 2, 'iva_prod' => 0],
            [...$base, 'id' => 3, 'nombre_sku' => 'Jabón', 'categoria_id' => 8, 'subcategoria_id' => 8, 'precio_unit_base' => 1.5, 'peso_id' => null],
            [...$base, 'id' => 4, 'sku' => 'AL-1', 'nombre_sku' => 'Alcohol gel', 'categoria_id' => 8, 'subcategoria_id' => 8],
        ] as $fila) {
            $legacy->table('productos')->insert($fila);
        }
    }

    public function test_imports_products_with_catalogs_as_text(): void
    {
        $this->artisan('legacy:importar-skus')->assertSuccessful();

        $sku = Sku::where('legacy_id', 1)->sole();
        $this->assertSame(['A-1', 'Cocina', 'Galón', 'Compac', 'General'], [$sku->codigo, $sku->categoria, $sku->presentacion, $sku->marca, $sku->grupo]);
        $this->assertSame(7.125, $sku->precio());
        $this->assertSame(4.0, $sku->peso());
        $this->assertSame(EstadoSku::Activo, $sku->estado);
        $this->assertSame(TarifaIva::General, $sku->iva);
    }

    public function test_repeated_or_missing_codes_are_kept_and_reported(): void
    {
        $this->artisan('legacy:importar-skus')->expectsOutputToContain('código A-1 repetido')->assertSuccessful();

        $repetido = Sku::where('legacy_id', 2)->sole();
        $this->assertSame('A-1-REP-2', $repetido->codigo);
        $this->assertSame(EstadoSku::Inactivo, $repetido->estado);
        $this->assertSame(TarifaIva::Cero, $repetido->iva);
        $this->assertSame('SIN-CODIGO-3', Sku::where('legacy_id', 3)->sole()->codigo);
    }

    public function test_bulk_products_keep_their_price_per_kilo_or_litre(): void
    {
        $this->artisan('legacy:importar-skus')->assertSuccessful();

        $jabon = Sku::where('legacy_id', 3)->sole();
        $this->assertSame(PrecioPor::Kilo, $jabon->precio_por);
        $this->assertSame(30.0, $jabon->precio());
        $this->assertSame(20.0, $jabon->peso());
        $this->assertSame(PrecioPor::Litro, Sku::where('legacy_id', 4)->sole()->precio_por);
    }

    public function test_copies_photos_and_can_be_repeated(): void
    {
        Storage::fake(Sku::DISCO_FOTOS);
        $carpeta = sys_get_temp_dir().'/fotos-'.uniqid();
        File::ensureDirectoryExists($carpeta);
        $foto = UploadedFile::fake()->image('x.jpg');
        File::copy($foto->getPathname(), "{$carpeta}/foto uno.jpg");

        $this->artisan('legacy:importar-skus', ['--fotos' => $carpeta])->assertSuccessful();
        $this->artisan('legacy:importar-skus', ['--fotos' => $carpeta])->assertSuccessful();
        File::deleteDirectory($carpeta);

        $this->assertSame(4, Sku::count());
        $this->assertSame('skus/antiguo-1.jpg', Sku::where('legacy_id', 1)->sole()->foto);
        Storage::disk(Sku::DISCO_FOTOS)->assertExists('skus/antiguo-1.jpg');
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('legacy:importar-skus', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Sku::count());
    }
}
