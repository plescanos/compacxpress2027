<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Presentaciones que faltaban de la tabla subcategoria_productos (ids 18 a 33).
 * Varios, Bamboo Simile y Merchandising no son una presentación: se cargan como etiquetas.
 */
return new class extends Migration
{
    /** id antiguo => [nombre, slug, orden, kilos o litros]; Saco y Paquete no tienen un tamaño fijo */
    private const PRESENTACIONES = [
        18 => ['70 ml', '70_ml', 20, 0.07],
        19 => ['20Kg. Industriales', '20kg_industriales', 460, 20],
        22 => ['30Kg. Industriales', '30kg_industriales', 500, 30],
        23 => ['60Kg. Industriales', '60kg_industriales', 530, 60],
        24 => ['1 Kg.', '1_kg', 360, 1],
        25 => ['Saco', 'saco', 1000, null],
        26 => ['35Kg. Industriales', '35kg_industriales', 520, 35],
        27 => ['Paquete', 'paquete', 1200, null],
        28 => ['1 Galón Industrial', '1_galon_industrial', 320, 3.785],
        29 => ['230 ml', '230_ml', 70, 0.23],
        30 => ['150 ml', '150_ml', 30, 0.15],
        31 => ['400 gr', '400_gr', 160, 0.4],
        32 => ['200ml Cosmética', '200ml_cosmetica', 50, 0.2],
        33 => ['200ml', '200ml', 40, 0.2],
    ];

    public function up(): void
    {
        foreach (self::PRESENTACIONES as $id => [$nombre, $slug, $orden, $contenido]) {
            if (DB::table('presentaciones')->where('legacy_id', $id)->exists()) {
                continue;
            }

            // Pudo crearse al escribirla en un SKU: se completa con su id y su orden, sin cambiar lo demás.
            $existente = DB::table('presentaciones')->where('slug', $slug)->orWhere('nombre', $nombre)->first();

            if ($existente !== null) {
                DB::table('presentaciones')->where('id', $existente->id)->whereNull('legacy_id')->update(['legacy_id' => $id, 'orden' => $orden, 'updated_at' => now()]);

                continue;
            }

            DB::table('presentaciones')->insert([
                'legacy_id' => $id, 'nombre' => $nombre, 'slug' => $slug, 'orden' => $orden, 'contenido' => $contenido,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Las que ya usa algún SKU se conservan. */
    public function down(): void
    {
        DB::table('presentaciones')
            ->whereIn('legacy_id', array_keys(self::PRESENTACIONES))
            ->whereNotIn('slug', DB::table('skus')->whereNotNull('presentacion')->distinct()->pluck('presentacion'))
            ->delete();
    }
};
