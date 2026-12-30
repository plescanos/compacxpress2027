<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cartel de la fábrica: terminación => envase, capacidad en kg, respirador, tapa con accesorio, etiqueta, para quién.
     * Null es "el cartel no lo indica".
     */
    private const ARMADOS = [
        '001' => ['Caneca blanca', 20, null, null, 'Comercial', 'franquiciado'],
        '002' => ['Caneca azul reciclada', 30, false, true, 'Genérica', 'hotelero'],
        '003' => ['Caneca azul reciclada', 30, false, false, 'Genérica', 'corporativo'],
        '004' => ['Caneca azul reciclada', 30, false, false, 'Comercial', 'franquiciado'],
        '005' => ['Caneca azul reciclada', 30, true, false, 'Genérica', 'franquiciado'],
        '006' => ['Caneca azul reciclada', 30, true, true, 'Genérica', 'hotelero'],
        '007' => ['Caneca azul reciclada', 35, false, false, 'Genérica', 'franquiciado'],
        '008' => ['Caneca azul reciclada', 35, false, false, 'Comercial', 'corporativo'],
        '009' => ['Caneca reciclada', 60, false, false, 'Comercial', 'distribuidor'],
        '010' => ['Caneca reciclada', 220, false, false, 'Comercial', 'distribuidor'],
    ];

    /** La única definida por la empresa. En las demás, "para quién" es un valor de relleno hasta que se confirme. */
    private const CONFIRMADA = '004';

    public function up(): void
    {
        Schema::create('armados', function (Blueprint $table) {
            $table->id();
            $table->string('terminacion', 10)->unique()->comment('Final del código del SKU; es lo que guarda el SKU');
            $table->string('envase', 100);
            $table->decimal('capacidad_kg', 10, 3)->nullable()->comment('Lo que cabe en el envase, no lo que trae el SKU');
            $table->boolean('respirador')->nullable()->comment('Nulo: no se indica');
            $table->boolean('tapa_con_accesorio')->nullable()->comment('Nulo: no se indica');
            $table->string('etiqueta', 100)->nullable();
            $table->json('tipos_cliente')->nullable()->comment('Palabras de ClientType; nulo es para todos');
            $table->boolean('por_confirmar')->default(false)->comment('tipos_cliente es un valor de relleno');
            $table->timestamps();
        });

        Schema::table('skus', function (Blueprint $table) {
            $table->string('armado', 10)->nullable()->index()->comment('armados.terminacion; nulo si no es una caneca');
            $table->json('tipos_cliente')->nullable()->comment('Excepción de este SKU; nulo usa los de su armado');
        });

        foreach (self::ARMADOS as $terminacion => [$envase, $capacidad, $respirador, $accesorio, $etiqueta, $tipo]) {
            DB::table('armados')->insert([
                'terminacion' => $terminacion,
                'envase' => $envase,
                'capacidad_kg' => $capacidad,
                'respirador' => $respirador,
                'tapa_con_accesorio' => $accesorio,
                'etiqueta' => $etiqueta,
                'tipos_cliente' => json_encode([$tipo]),
                'por_confirmar' => $terminacion !== self::CONFIRMADA,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Misma regla de Armado::proponer(), copiada para que esta migración no cambie si la regla cambia después.
        foreach (DB::table('skus')->get(['id', 'codigo', 'nombre']) as $sku) {
            if (preg_match('/-(\d{3})$/', $sku->codigo, $partes)
                && isset(self::ARMADOS[$partes[1]])
                && preg_match('/\bCAN(ECA)?S?\b|\bDISPENSADOR|\b([2-9]\d|[12]\d{2})\s*KGS?\b/iu', $sku->nombre)
                && ! preg_match('/\b(EMPAQUE|REPUESTO|LLAVE|V[AÁ]LVULA|SACO|FUNDA|CAJA)/iu', $sku->nombre)) {
                DB::table('skus')->where('id', $sku->id)->update(['armado' => $partes[1]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->dropIndex(['armado']);
            $table->dropColumn(['armado', 'tipos_cliente']);
        });
        Schema::dropIfExists('armados');
    }
};
