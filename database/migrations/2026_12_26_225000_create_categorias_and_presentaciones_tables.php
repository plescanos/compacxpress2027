<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Orden, color y demás datos de las categorías y presentaciones. Los SKU guardan su slug, no un id.
 * Parte con las del extranet antiguo; `legacy_id` permite cargar archivos que traen categoria_id y subcategoria_id.
 */
return new class extends Migration
{
    /** id antiguo => [nombre, slug, orden, imagen, color] */
    private const CATEGORIAS = [
        2 => ['Alcohol', 'alcohol', 100, 'alcohol.png', 'e42528'],
        3 => ['Desinfectantes', 'desinfectantes', 200, 'desinfectantes.png', 'c28e00'],
        4 => ['Lavandería', 'lavanderia', 300, 'lavanderia.png', '27b03b'],
        5 => ['Cocina', 'cocina', 400, 'cocina.png', '028fc3'],
        6 => ['Limpieza del Hogar', 'limpieza_hogar', 500, 'limpieza_hogar.png', 'e5629c'],
        7 => ['Cuidado Corporal', 'cuidado_corporal', 600, 'cuidado_personal.png', '015088'],
        8 => ['Producto Para Dispensador', 'dispensador', 700, 'dispensador.png', '856235'],
        15 => ['Genérico', 'generico', 800, 'genericos.png', '6731b7'],
        16 => ['Industriales', 'industriales', 900, 'industriales.png', '7f3939'],
        17 => ['Línea Económica', 'economica', 1000, 'linea_economica.png', '707070'],
        18 => ['Cosmética', 'cosmetica', 1100, 'cosmetica.png', 'ba007c'],
        19 => ['Merchandising', 'merchandising', 1200, 'merchandising.png', '227d91'],
    ];

    /**
     * id antiguo => [nombre, slug, orden, kilos o litros]. Eran las subcategorías; se dejan fuera las que no son
     * tamaños (Promoción, Microlimpia, Envases). Las posteriores a la 16 llegan con el archivo de subcategorías.
     */
    private const PRESENTACIONES = [
        1 => ['500 ml', '500_ml', 80, 0.5],
        2 => ['600 ml', '600_ml', 100, 0.6],
        3 => ['1000 ml', '1000_ml', 150, 1],
        4 => ['1 litro', '1_litro', 200, 1],
        5 => ['Medio galón', 'medio_galon', 250, 1.893],
        6 => ['1 Galón', '1_galon', 300, 3.785],
        7 => ['5000 ml.', '5000_ml', 170, 5],
        8 => ['20Kg. Dispensador', '20kg_dispensador', 470, 20],
        9 => ['20Kg. Sellado', '20kg_sellado', 450, 20],
        10 => ['60Kg. Dispensador', '60kg_dispensador', 550, 60],
        11 => ['220Kg. Dispensador', '220kg_dispensador', 600, 220],
        14 => ['30Kg. Dispensador', '30kg_dispensador', 510, 30],
        16 => ['10Kg. Dispensador', '10kg_dispensador', 370, 10],
    ];

    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('slug', 120)->unique()->comment('Lo que guarda el SKU');
            $table->unsignedInteger('orden')->default(0)->index();
            $table->string('color', 6)->nullable()->comment('Hexadecimal sin #');
            $table->string('imagen')->nullable()->comment('Nombre del archivo en el extranet antiguo');
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('presentaciones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('slug', 120)->unique()->comment('Lo que guarda el SKU');
            $table->unsignedInteger('orden')->default(0)->index();
            $table->decimal('contenido', 10, 3)->nullable()->comment('Kilos o litros; nulo si no es un tamaño');
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        $fechas = ['created_at' => now(), 'updated_at' => now()];

        foreach (self::CATEGORIAS as $id => [$nombre, $slug, $orden, $imagen, $color]) {
            DB::table('categorias')->insert(['legacy_id' => $id, 'nombre' => $nombre, 'slug' => $slug, 'orden' => $orden, 'imagen' => $imagen, 'color' => $color, ...$fechas]);
        }
        foreach (self::PRESENTACIONES as $id => [$nombre, $slug, $orden, $contenido]) {
            DB::table('presentaciones')->insert(['legacy_id' => $id, 'nombre' => $nombre, 'slug' => $slug, 'orden' => $orden, 'contenido' => $contenido, ...$fechas]);
        }

        $this->agregarLasUsadas('categoria', 'categorias', $fechas);
        $this->agregarLasUsadas('presentacion', 'presentaciones', $fechas);
    }

    /**
     * Las que ya se escribieron en los SKU: se agregan a la tabla y el SKU pasa a guardar el slug.
     *
     * @param  array<string, mixed>  $fechas
     */
    private function agregarLasUsadas(string $columna, string $tabla, array $fechas): void
    {
        $slug = fn (string $texto): string => Str::slug(preg_replace('/(?<=\d)[.,\/](?=\d)/', ' ', $texto), '_');

        foreach (DB::table('skus')->whereNotNull($columna)->distinct()->pluck($columna) as $usada) {
            $registrado = DB::table($tabla)->get(['nombre', 'slug'])->first(fn (object $fila): bool => in_array($slug($usada), [$slug($fila->nombre), $fila->slug], true))?->slug;

            if ($registrado === null) {
                $registrado = $slug($usada);
                DB::table($tabla)->insert(['nombre' => $usada, 'slug' => $registrado, 'orden' => (int) DB::table($tabla)->max('orden') + 10, ...$fechas]);
            }

            DB::table('skus')->where($columna, $usada)->update([$columna => $registrado]);
        }
    }

    public function down(): void
    {
        foreach (['categoria' => 'categorias', 'presentacion' => 'presentaciones'] as $columna => $tabla) {
            foreach (DB::table($tabla)->get(['nombre', 'slug']) as $fila) {
                DB::table('skus')->where($columna, $fila->slug)->update([$columna => $fila->nombre]);
            }
        }

        Schema::dropIfExists('presentaciones');
        Schema::dropIfExists('categorias');
    }
};
