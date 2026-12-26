<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ya no se separan productos y kits: todo SKU tiene su propio precio y peso.
 * Los kits que existan quedan con el precio y el peso que tenían, y lo que contenían pasa a su descripción.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('skus')->where('tipo', 'kit')->get() as $kit) {
            $lineas = DB::table('sku_componentes')
                ->join('skus', 'skus.id', '=', 'sku_componentes.componente_id')
                ->where('kit_id', $kit->id)
                ->orderBy('sku_componentes.id')
                ->get(['skus.*', 'cantidad']);

            if ($lineas->isEmpty()) {
                continue;
            }

            $datos = [
                'descripcion' => trim($kit->descripcion."\nContiene: ".$lineas->map(fn (object $sku): string => "{$sku->cantidad} × {$sku->nombre} ({$sku->codigo})")->join(', ').'.'),
                'peso_kg' => $this->sumar($lineas, fn (object $sku): ?float => $sku->peso_kg === null ? null : (float) $sku->peso_kg),
            ];

            if ($kit->precio_kit !== 'propio') {
                $datos['precio_base'] = $this->sumar($lineas, $this->precio(...));
                $datos['iva'] = $lineas->every(fn (object $sku): bool => $sku->iva === 'cero') ? 'cero' : 'general';
            }

            DB::table('skus')->where('id', $kit->id)->update($datos);
        }

        Schema::dropIfExists('sku_componentes');
        Schema::table('skus', function (Blueprint $table) {
            $table->dropColumn(['tipo', 'precio_kit']);
        });
    }

    private function precio(object $sku): ?float
    {
        if ($sku->precio_base === null) {
            return null;
        }
        if ($sku->precio_por === 'unidad') {
            return (float) $sku->precio_base;
        }

        return $sku->contenido === null ? null : round($sku->precio_base * $sku->contenido, 3);
    }

    /**
     * @param  iterable<object>  $lineas
     * @param  callable(object): ?float  $valor
     */
    private function sumar(iterable $lineas, callable $valor): ?float
    {
        $total = 0.0;

        foreach ($lineas as $sku) {
            $unitario = $valor($sku);

            if ($unitario === null) {
                return null;
            }

            $total += $unitario * $sku->cantidad;
        }

        return round($total, 3);
    }

    /** Devuelve la estructura; los kits no se rearman. */
    public function down(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->string('tipo', 20)->default('simple');
            $table->string('precio_kit', 20)->nullable();
        });

        Schema::create('sku_componentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')->constrained('skus')->cascadeOnDelete();
            $table->foreignId('componente_id')->constrained('skus')->restrictOnDelete();
            $table->unsignedInteger('cantidad')->default(1);
            $table->timestamps();
            $table->unique(['kit_id', 'componente_id']);
        });
    }
};
