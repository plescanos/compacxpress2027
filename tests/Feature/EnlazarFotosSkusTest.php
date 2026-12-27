<?php

namespace Tests\Feature;

use App\Models\Sku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnlazarFotosSkusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Sku::DISCO_FOTOS);
    }

    private function archivo(string $nombre, ?string $contenido = null): void
    {
        Storage::disk(Sku::DISCO_FOTOS)->put("images_skus/{$nombre}", $contenido ?? UploadedFile::fake()->image('x.jpg')->getContent());
    }

    public function test_links_photos_by_file_name_without_touching_the_originals_or_existing_photos(): void
    {
        // La tilde de "jabón" va separada de su letra, como la guarda macOS.
        foreach (['1 (002).jpg', "Jabo\u{0301}n  Galon.JPG", 'cloro.jpg', 'sobra.jpg', 'tapa.jpg', 'tapa.webp'] as $nombre) {
            $this->archivo($nombre);
        }
        $this->archivo('texto.jpg', 'no es una foto');
        Storage::disk(Sku::DISCO_FOTOS)->put('skus/propia.jpg', 'propia');

        $exacta = Sku::factory()->create(['foto_archivo' => '1 (002).jpg']);
        $compartida = Sku::factory()->create(['foto_archivo' => '1 (002).jpg']);
        $parecida = Sku::factory()->create(['foto_archivo' => 'jabón galon.jpg']);
        $otraExtension = Sku::factory()->create(['foto_archivo' => 'cloro.png']);
        $conSimbolos = Sku::factory()->create(['foto_archivo' => 'jabÃ³n galon.jpg']);
        $propia = Sku::factory()->create(['foto' => 'skus/propia.jpg', 'foto_archivo' => 'sobra2.jpg']);
        $falta = Sku::factory()->create(['codigo' => 'FALTA-1', 'foto_archivo' => 'no-esta.jpg']);
        $dudosa = Sku::factory()->create(['foto_archivo' => 'tapa.png']);
        $danada = Sku::factory()->create(['codigo' => 'DANADA-1', 'foto_archivo' => 'texto.jpg']);

        $this->artisan('skus:enlazar-fotos')
            ->expectsOutputToContain('sobra.jpg')
            ->expectsOutputToContain('FALTA-1')
            ->expectsOutputToContain('tapa.jpg o tapa.webp')
            ->assertSuccessful();

        foreach ([$exacta, $compartida, $parecida, $otraExtension, $conSimbolos] as $sku) {
            $this->assertNotNull($sku->refresh()->foto);
            $this->assertNull($sku->fotoFaltante());
        }
        $this->assertSame('skus/propia.jpg', $propia->refresh()->foto);
        $this->assertNull($falta->refresh()->foto);
        $this->assertNull($danada->refresh()->foto);
        $this->assertNull($dudosa->refresh()->foto);
        $this->assertCount(7, Storage::disk(Sku::DISCO_FOTOS)->files('images_skus'));

        // Cambiar la foto de uno no afecta al original ni al otro SKU que la comparte.
        $exacta->update(['foto' => null]);
        Storage::disk(Sku::DISCO_FOTOS)->assertExists(['images_skus/1 (002).jpg', $compartida->foto]);
    }

    public function test_takes_only_the_file_name_from_the_products_table(): void
    {
        $this->archivo('a.jpg');
        $this->archivo('b.jpg');
        $corregido = Sku::factory()->create(['codigo' => 'NUEVO-1', 'nombre' => 'Corregido', 'legacy_id' => 10]);
        $otro = Sku::factory()->create(['codigo' => 'VIEJO-1', 'legacy_id' => 11]);
        $sinId = Sku::factory()->create(['codigo' => 'M-1']);
        $tabla = tempnam(sys_get_temp_dir(), 'productos').'.csv';
        file_put_contents($tabla, "id,sku,nombre_sku,img_file\n10,VIEJO-1,Antes,a.jpg\n99,VIEJO-1,Ajeno,b.jpg\n12,M-1,Antes,b.jpg\n");

        $this->artisan('skus:enlazar-fotos')->expectsOutputToContain('--nombres=')->assertSuccessful();
        $this->artisan('skus:enlazar-fotos', ['--nombres' => $tabla])->assertSuccessful();
        unlink($tabla);

        $this->assertSame(['NUEVO-1', 'Corregido', 'a.jpg'], [$corregido->refresh()->codigo, $corregido->nombre, $corregido->foto_archivo]);
        $this->assertNotNull($corregido->foto);
        $this->assertNull($otro->refresh()->foto_archivo);
        $this->assertSame('b.jpg', $sinId->refresh()->foto_archivo);
    }

    public function test_a_missing_folder_or_a_table_without_file_names_changes_nothing(): void
    {
        $this->artisan('skus:enlazar-fotos')->expectsOutputToContain('No existe la carpeta')->assertFailed();

        $this->archivo('a.jpg');
        $tabla = tempnam(sys_get_temp_dir(), 'productos').'.csv';
        file_put_contents($tabla, "sku,nombre\nA,B\n");
        $this->artisan('skus:enlazar-fotos', ['--nombres' => $tabla])->expectsOutputToContain('img_file')->assertFailed();
        unlink($tabla);
    }
}
