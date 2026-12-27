<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El precio del SKU pasa a ser el PVP, con IVA incluido.
 *
 * Los traídos del extranet antiguo ya tenían ese valor (pvp_sku_base) y no cambian. Los escritos a mano o con la
 * plantilla estaban sin IVA: se les suma, para que el precio final siga siendo el mismo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->convertir(fn (float $precio, float $factor): float => $precio * $factor);

        Schema::table('skus', fn (Blueprint $table) => $table->renameColumn('precio_base', 'pvp'));
    }

    public function down(): void
    {
        Schema::table('skus', fn (Blueprint $table) => $table->renameColumn('pvp', 'precio_base'));

        $this->convertir(fn (float $precio, float $factor): float => $precio / $factor);
    }

    /** @param  Closure(float, float): float  $calcular */
    private function convertir(Closure $calcular): void
    {
        $factor = 1 + (float) config('skus.iva_general') / 100;

        DB::table('skus')->whereNull('legacy_id')->where('iva', 'general')->whereNotNull('precio_base')->orderBy('id')
            ->each(fn (object $sku) => DB::table('skus')->where('id', $sku->id)->update(['precio_base' => round($calcular((float) $sku->precio_base, $factor), 3)]));
    }
};
